<?php

declare(strict_types=1);

namespace Apps\public_site\Forms;

use Core\Forms\Form;
use Core\Forms\FormField;

/** POST /api/public/contacts (old PublicContactSubmitView). "subject" is kept inside the message. */
final class ContactForm extends Form
{
    protected function fields(): array
    {
        return [
            'name' => FormField::char(max: 255),
            'email' => FormField::email(),
            'phone' => FormField::char(required: false, max: 50),
            'subject' => FormField::char(required: false, max: 255),
            'message' => FormField::char(max: 5000),
        ];
    }

    protected function clean(array $data): array
    {
        if ($data['subject'] !== '') {
            $data['message'] = "หัวข้อ: {$data['subject']}\n\n{$data['message']}";
        }
        unset($data['subject']);
        return $data;
    }
}
