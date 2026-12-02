<?php

declare(strict_types=1);

namespace Apps\accounts\Forms;

use Core\Forms\Form;
use Core\Forms\FormField;

final class LoginForm extends Form
{
    protected function fields(): array
    {
        return [
            'username' => FormField::char(max: 150),
            'password' => FormField::char(max: 128, strip: false),
            'next' => FormField::char(required: false, max: 500),
        ];
    }
}
