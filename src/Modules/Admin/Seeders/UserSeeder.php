<?php

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\Admin\Seeders;

use Modules\Admin\Service\DemoMode;
use Alxarafe\Infrastructure\Persistence\Seeder;
use Modules\Admin\Model\User;

class UserSeeder extends Seeder
{
    /**
     * Returns the name of the seeder table.
     */

    /**
     * Auto generated seed file
     *
     * @return void
     * @psalm-suppress UndefinedConstant
     */
    protected function run($modelClass): void
    {
        self::restoreAccounts();
    }

    /**
     * Restore the deterministic demo accounts without touching unrelated users.
     *
     * Existing accounts keep their role and personal preferences; credentials,
     * display name and administrator flag are reset to the documented values.
     *
     * @return int Number of demo accounts restored.
     */
    public static function resetDemoAccounts(): int
    {
        if (!DemoMode::isEnabled()) {
            throw new \RuntimeException('Demo mode is disabled. Refusing to reset demo accounts.');
        }

        return User::getConnectionResolver()->connection()->transaction(fn (): int => self::restoreAccounts());
    }

    private static function restoreAccounts(): int
    {
        $accounts = [
            ['name' => 'admin', 'email' => 'admin@alxarafe.com', 'is_admin' => true],
            ['name' => 'user', 'email' => 'user@alxarafe.com', 'is_admin' => false],
            ['name' => 'tester', 'email' => 'tester@alxarafe.com', 'is_admin' => false],
            ['name' => 'gestor', 'email' => 'gestor@alxarafe.com', 'is_admin' => false],
            ['name' => 'auditor', 'email' => 'auditor@alxarafe.com', 'is_admin' => false],
        ];

        $hashedPassword = password_hash('password', PASSWORD_BCRYPT);
        $restored = 0;

        foreach ($accounts as $account) {
            $user = User::query()->where('email', $account['email'])->first();

            if ($user === null) {
                $nameConflict = User::query()->where('name', $account['name'])->first();
                if ($nameConflict !== null) {
                    throw new \RuntimeException(sprintf(
                        'Cannot restore demo account "%s": the name is already used by %s.',
                        $account['name'],
                        $nameConflict->email
                    ));
                }

                $user = new User();
                $user->email = $account['email'];
            } else {
                $nameConflict = User::query()
                    ->where('name', $account['name'])
                    ->whereKeyNot($user->getKey())
                    ->first();

                if ($nameConflict !== null) {
                    throw new \RuntimeException(sprintf(
                        'Cannot restore demo account "%s": the name is already used by %s.',
                        $account['name'],
                        $nameConflict->email
                    ));
                }
            }

            $user->name = $account['name'];
            $user->password = $hashedPassword;
            $user->is_admin = $account['is_admin'];

            if (!$user->save()) {
                throw new \RuntimeException('Could not save demo account: ' . $account['email']);
            }

            $restored++;
        }

        return $restored;
    }

    protected static function model(): string
    {
        return User::class;
    }
}
