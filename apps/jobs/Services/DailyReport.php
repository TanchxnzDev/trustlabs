<?php

declare(strict_types=1);

namespace Apps\jobs\Services;

use Apps\catalog\Services\Pricing;
use Apps\jobs\Models\Job;
use Apps\jobs\Models\WorkflowEvent;
use Core\Forms\ValidationError;
use Core\Http\Request;

/** workflows.report_period() + daily_stats(): jobs and money received in a date range (Bangkok days). */
final class DailyReport
{
    /** @return array{0:string,1:string} start and end day, YYYY-MM-DD */
    public static function period(Request $r): array
    {
        $q = $r->query;
        $valid = static function (string $d): bool {
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
            return $dt !== false && $dt->format('Y-m-d') === $d;
        };
        $month = is_string($q['month'] ?? null) ? $q['month'] : '';
        if ($month !== '') {
            $start = $month . '-01';
            if (!$valid($start)) {
                throw new ValidationError('กรุณาระบุช่วงวันที่ให้ถูกต้อง โดยวันเริ่มต้นไม่เกินวันสิ้นสุด');
            }
            $end = (new \DateTimeImmutable($start))->modify('last day of this month')->format('Y-m-d');
            return [$start, $end];
        }
        $today = (new \DateTimeImmutable('now', local_tz()))->format('Y-m-d');
        $start = is_string($q['date_from'] ?? null) && $q['date_from'] !== '' ? $q['date_from'] : $today;
        $end = is_string($q['date_to'] ?? null) && $q['date_to'] !== '' ? $q['date_to'] : $start;
        if (!$valid($start) || !$valid($end) || $start > $end) {
            throw new ValidationError('กรุณาระบุช่วงวันที่ให้ถูกต้อง โดยวันเริ่มต้นไม่เกินวันสิ้นสุด');
        }
        return [$start, $end];
    }

    public static function label(string $start, string $end): string
    {
        $fmt = static fn (string $d) => (new \DateTimeImmutable($d))->format('d/m/Y');
        return $start === $end ? $fmt($start) : $fmt($start) . ' - ' . $fmt($end);
    }

    /** @return array<string, int|float> */
    public static function stats(string $start, string $end): array
    {
        $range = ['created_at__date__gte' => $start, 'created_at__date__lte' => $end];
        $jobs = Job::objects()->filter($range);
        $stats = [
            'total_jobs' => $jobs->count(),
            'completed_jobs' => $jobs->filter(['status' => 'completed'])->count(),
            'authentic_jobs' => $jobs->filter(['result' => 'authentic'])->count(),
            'fake_jobs' => $jobs->filter(['result' => 'fake'])->count(),
            'inconclusive_jobs' => $jobs->filter(['result' => 'inconclusive'])->count(),
        ];
        $keys = ['revenue_cash', 'revenue_transfer', 'revenue_card', 'revenue_promptpay', 'revenue_member'];
        $amounts = array_fill_keys($keys, '0.00');
        $map = ['cash' => 'revenue_cash', 'transfer' => 'revenue_transfer', 'credit_card' => 'revenue_card', 'promptpay' => 'revenue_promptpay', 'wallet' => 'revenue_member', 'credit_balance' => 'revenue_member'];
        $shipping = '0.00';
        $seen = [];
        $events = WorkflowEvent::objects()->filter($range + ['action__in' => ['wallet_payment', 'counter_payment', 'payment_approve']])->orderBy('id');
        foreach ($events as $e) {
            $b = $e->booking;
            if ($b !== null && !isset($seen[$b->pk]) && isset($map[$b->payment_method])) {
                $snap = is_array($b->price_snapshot) ? $b->price_snapshot : [];
                $amounts[$map[$b->payment_method]] = bcadd($amounts[$map[$b->payment_method]], Pricing::money($snap['total'] ?? 0), 2);
                $shipping = bcadd($shipping, Pricing::money($snap['shipping_fee'] ?? 0), 2);
                $seen[$b->pk] = true;
            }
        }
        // Legacy rows have no payment event: they count on the day the job was taken in.
        foreach ($jobs->filter(['payment_status' => 'paid'])->orderBy('id') as $job) {
            if (!empty($job->price_snapshot) || ($job->booking_id !== null && isset($seen[$job->booking_id]))) {
                continue;
            }
            if (isset($map[$job->payment_method])) {
                $amounts[$map[$job->payment_method]] = bcadd($amounts[$map[$job->payment_method]], Pricing::money($job->price), 2);
            }
        }
        $refunds = '0.00';
        foreach (WorkflowEvent::objects()->filter($range + ['action' => 'refund_paid_out']) as $e) {
            $refunds = bcadd($refunds, Pricing::money($e->detail['amount'] ?? 0), 2);
        }
        $gross = array_reduce($amounts, fn ($c, $v) => bcadd($c, $v, 2), '0.00');
        foreach ($amounts as $k => $v) {
            $stats[$k] = (float) $v;
        }
        return $stats + [
            'shipping_received' => (float) $shipping,
            'gross_revenue' => (float) $gross,
            'refunds' => (float) $refunds,
            'total_revenue' => (float) bcsub($gross, $refunds, 2),
        ];
    }
}
