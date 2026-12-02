<?php

declare(strict_types=1);

namespace app\commands\seeders;

use app\models\User;
use app\services\AdminAccessRecovery;
use RuntimeException;
use Yii;

class UserSeeder
{
    /**
     * Add local test accounts and ensure default profile logo exists.
     *
     * @return int number of users inserted
     */
    public function run(): int
    {
        $records = [
            ['seed_admin', 'seed.admin@cafebara.test', 'Seed Admin', 'admin'],
            ['seed_admin2', 'seed.admin2@cafebara.test', 'Seed Admin 2', 'admin'],
                        ['seed_staff', 'seed.staff@cafebara.test', 'Seed Staff', 'staff'],
            ['seed_customer', 'seed.customer@cafebara.test', 'Seed Customer', 'customer'],
        ];
        $added = 0;
        $auth = Yii::$app->authManager;
        AdminAccessRecovery::restoreAdminRoleAccess();
        [$logoData, $logoMime, $logoName] = $this->loadDefaultLogo();

        foreach ($records as [$username, $email, $fullName, $roleName]) {
            $user = User::find()->where(['or', ['username' => $username], ['email' => $email]])->one();
            if ($user === null) {
                $user = new User([
                    'username' => $username,
                    'email' => $email,
                    'full_name' => $fullName,
                    'status' => User::STATUS_ACTIVE,
                ]);
                $user->setPassword('CafebaraTest123!');
                $user->generateAuthKey();
                $this->applyDefaultLogo($user, $logoData, $logoMime, $logoName);
                if (!$user->save()) {
                    continue;
                }

                $added++;
            } elseif ($user->image_data === null || $user->image_data === '') {
                $this->applyDefaultLogo($user, $logoData, $logoMime, $logoName);
                $user->save(false, ['image_data', 'image_mime', 'image_name', 'updated_at', 'updated_by']);
            }

            if ($auth->getRolesByUser($user->getId()) === []) {
                $role = $auth->getRole($roleName);
                if ($role !== null) {
                    $auth->assign($role, $user->getId());
                }
            }
        }

        return $added;
    }

    /**
     * @return array{string, string, string}
     */
    private function loadDefaultLogo(): array
    {
        $candidates = [
            Yii::getAlias('@app/web/Cafebara_logo-320.png'),
            Yii::getAlias('@app/web/Cafebara_logo.png'),
        ];
        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === null) {
            throw new RuntimeException('Default profile logo missing: web/Cafebara_logo-320.png or web/Cafebara_logo.png');
        }

        $data = file_get_contents($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'image/png';
        if ($data === false || $data === '') {
            throw new RuntimeException('Default profile logo is unreadable.');
        }

        return [$data, $mime, basename($path)];
    }

    private function applyDefaultLogo(User $user, string $data, string $mime, string $name): void
    {
        $user->image_data = $data;
        $user->image_mime = $mime;
        $user->image_name = $name;
    }
}
