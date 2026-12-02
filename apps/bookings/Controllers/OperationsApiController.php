<?php

declare(strict_types=1);

namespace Apps\bookings\Controllers;

use Apps\accounts\Support\Perm;
use Apps\bookings\Services\BookingFlow;
use Apps\bookings\Services\OperationsFlow;
use Apps\jobs\Models\Job;
use Apps\jobs\Pdf\ReturnLabelPdf;
use Core\Http\FileResponse;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/** The old cancellation, shipping, credit and settings API views (same paths and permissions). */
final class OperationsApiController
{
    private static function require(bool $ok, Request $r): void
    {
        if (!$ok) {
            throw PermissionDenied::for($r->user);
        }
    }

    /** GET operations (staff) */
    public function feed(Request $r): array
    {
        self::require(Perm::isStaff($r->user), $r);
        return OperationsFlow::feed($r);
    }

    /** PUT/POST bookings/<pk>/cancel (logged in) */
    public function cancel(Request $r, string $pk): array
    {
        return OperationsFlow::cancelRequest($r, $pk);
    }

    /** POST cancellations/<pk>/review (front desk) */
    public function cancelReview(Request $r, int $pk): array
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        return OperationsFlow::cancelReview($r, $pk);
    }

    /** POST bookings/<pk>/cancel-review (front desk) */
    public function bookingCancelReview(Request $r, string $pk): array
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        return OperationsFlow::bookingCancelReview($r, $pk);
    }

    /** POST jobs/<pk>/shipping (front desk) */
    public function shipping(Request $r, string $pk): array
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        return OperationsFlow::shipping($r, $pk);
    }

    /** GET jobs/<pk>/label (front desk): return label PDF download. */
    public function label(Request $r, string $pk): Response
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        $job = Job::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->first()
            ?? throw HttpException::notFound('No Job matches the given query.');
        return FileResponse::fromString(ReturnLabelPdf::render($job), 'application/pdf', "job-{$job->pk}-label.pdf", inline: false);
    }

    /** POST customer/topup/initiate (logged in) */
    public function topupInitiate(Request $r): Response
    {
        self::require($r->user !== null, $r);
        return new JsonResponse(OperationsFlow::topupInitiate($r), 201);
    }

    /** POST customer/topup/submit-slip (logged in) */
    public function topupSlip(Request $r): array
    {
        self::require($r->user !== null, $r);
        return OperationsFlow::topupSlip($r);
    }

    /** GET/POST topups/<pk>/review (administrator) */
    public function topupReview(Request $r, int $pk): array
    {
        self::require(Perm::isAdministrator($r->user), $r);
        return OperationsFlow::topupReview($r, $pk);
    }

    /** POST members/credit (administrator) */
    public function creditAdjust(Request $r): array
    {
        self::require(Perm::isAdministrator($r->user), $r);
        return OperationsFlow::creditAdjust($r);
    }

    /** GET members/transactions (staff) */
    public function creditHistory(Request $r): array
    {
        self::require(Perm::isStaff($r->user), $r);
        return OperationsFlow::creditHistory();
    }

    /** GET/PUT settings/checkout (administrator) */
    public function pricingSettings(Request $r): array
    {
        self::require(Perm::isAdministrator($r->user), $r);
        return OperationsFlow::pricingSettings($r);
    }

    /**
     * POST payments/charge, payments/promptpay/webhook, customer/topup/charge-card: external payment
     * providers are not connected (stub, as in the old system).
     */
    public function disabledPayment(Request $r): Response
    {
        return new JsonResponse(['error' => 'ช่องทางนี้ยังไม่เปิดใช้งาน กรุณาใช้ QR พร้อมส่งสลิปให้ผู้ดูแลตรวจสอบ'], 409);
    }
}
