<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Auth\Auth;
use Core\Console\Command;

final class ChangePasswordCommand extends Command
{
    public string $name = 'changepassword';
    public string $help = 'Set a user password: changepassword <username>';

    public function handle(array $args, array $options): int
    {
        $model = Auth::userModel();
        $user = $model::objects()->filter(['username__iexact' => $args[0] ?? ''])->first();
        if ($user === null) {
            $this->error('User not found');
            return 1;
        }
        $password = (string) (getenv('NEW_PASSWORD') ?: $this->ask('New password:', true));
        if (strlen($password) < 8) {
            $this->error('Password must be at least 8 characters.');
            return 1;
        }
        Auth::setPassword($user, $password);
        $user->save(['password']);
        $this->success('Password changed.');
        return 0;
    }
}
