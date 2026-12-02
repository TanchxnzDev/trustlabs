<?php

declare(strict_types=1);

namespace Apps\public_site\Forms;

use Core\Forms\Form;
use Core\Forms\FormField;

/** POST /api/public/partners (old PublicPartnerSubmitView). "website" is kept inside the message. */
final class PartnerForm extends Form
{
    protected function fields(): array
    {
        return [
            'business_name' => FormField::char(max: 255),
            'contact_name' => FormField::char(max: 255),
            'email' => FormField::email(),
            'phone' => FormField::char(max: 50),
            'website' => FormField::char(required: false, max: 500),
            'message' => FormField::text(max: 5000),
        ];
    }

    protected function clean(array $data): array
    {
        if ($data['website'] !== '') {
            $data['message'] = trim("เว็บไซต์/เพจ: {$data['website']}\n\n{$data['message']}");
        }
        unset($data['website']);
        return $data;
    }
}
