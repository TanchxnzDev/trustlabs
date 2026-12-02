<?php

declare(strict_types=1);

namespace Apps\public_site\Controllers;

use Apps\accounts\Support\Perm;
use Apps\public_site\Models\Contact;
use Apps\public_site\Models\Partner;
use Core\Db\Model;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/** Staff side of the contact and partner forms (old contacts_list / partners_list / *_detail). */
final class InquiryAdminController
{
    private static function require(Request $r): void
    {
        if (!Perm::isStaff($r->user)) {
            throw PermissionDenied::for($r->user);
        }
    }

    public static function contactArray(Contact $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone, 'message' => $c->message, 'status' => $c->status, 'created_at' => $c->created_at];
    }

    public static function partnerArray(Partner $p): array
    {
        return ['id' => $p->id, 'business_name' => $p->business_name, 'contact_name' => $p->contact_name, 'email' => $p->email, 'phone' => $p->phone,
            'message' => $p->message, 'status' => $p->status, 'created_at' => $p->created_at];
    }

    /** GET contacts (staff) */
    public function contacts(Request $r): array
    {
        self::require($r);
        return array_map([self::class, 'contactArray'], Contact::objects()->orderBy('-created_at')->toList());
    }

    /** GET partners (staff) */
    public function partners(Request $r): array
    {
        self::require($r);
        return array_map([self::class, 'partnerArray'], Partner::objects()->orderBy('-created_at')->toList());
    }

    /** PUT / DELETE contacts/<pk> (staff) */
    public function contact(Request $r, int $pk): Response
    {
        self::require($r);
        return $this->update($r, Contact::objects()->filter(['pk' => $pk])->first(), 'read', 'Contact');
    }

    /** PUT / DELETE partners/<pk> (staff) */
    public function partner(Request $r, int $pk): Response
    {
        self::require($r);
        return $this->update($r, Partner::objects()->filter(['pk' => $pk])->first(), 'approved', 'Partner');
    }

    private function update(Request $r, ?Model $m, string $default, string $kind): Response
    {
        if ($m === null) {
            throw HttpException::notFound("No {$kind} matches the given query.");
        }
        if ($r->method === 'DELETE') {
            $m->delete();
            return new JsonResponse(['status' => 'success', 'message' => "{$kind} deleted"]);
        }
        $status = $r->data()['status'] ?? $default;
        $m->status = mb_substr(is_scalar($status) ? (string) $status : $default, 0, 20);
        $m->save();
        return new JsonResponse(['status' => 'success', 'message' => "{$kind} updated"]);
    }
}
