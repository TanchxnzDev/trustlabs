<?php

declare(strict_types=1);

namespace Core\Console\Commands;

use Core\Auth\Auth;
use Core\Console\Command;

/** createsuperuser [--username=x --email=y]; password from prompt or DJANGO_SUPERUSER_PASSWORD-like env. */
final class CreateSuperuserCommand extends Command
{
    public string $name = 'createsuperuser';
    public string $help = 'Create an admin login (--username= --email=; password asked or SUPERUSER_PASSWORD env)';

    public function handle(array $args, array $options): int
    {
        $model = Auth::userModel();
        $username = is_string($options['username'] ?? null) ? $options['username'] : $this->ask('Username:');
        if ($username === '') {
            $this->error('Username is required');
            return 1;
        }
        if ($model::objects()->filter(['username__iexact' => $username])->exists()) {
            $this->error('That username is already taken.');
            return 1;
        }
        $password = (string) (getenv('SUPERUSER_PASSWORD') ?: $this->ask('Password:', true));
        if (strlen($password) < 8) {
            $this->error('Password must be at least 8 characters.');
            return 1;
        }
        $user = new $model([
            'username' => $username,
            'email' => is_string($options['email'] ?? null) ? $options['email'] : '',
            'is_superuser' => true,
            'is_staff' => true,
            'role' => 'admin',
        ]);
        Auth::setPassword($user, $password);
        $user->save();
        $this->success("Superuser '{$username}' created.");
        return 0;
    }
}
