<?php

declare(strict_types=1);

namespace app\tests\Unit\Controllers;

use app\controllers\AdminUserController;
use app\models\User;
use Codeception\Test\Unit;
use Yii;
use yii\rbac\DbManager;
use yii\web\UploadedFile;

final class AdminUserRoleAssignmentTest extends Unit
{
    public function testRoleAssignmentUpdatesRbacAndUserAuditFields(): void
    {
        $suffix = substr(bin2hex(random_bytes(4)), 0, 8);
        Yii::$app->set('authManager', DbManager::class);
        $actor = $this->createUser('audit_actor_' . $suffix);
        $target = $this->createUser('audit_target_' . $suffix);
        $auth = Yii::$app->authManager;
        $auth->assign($auth->getRole('customer'), $target->id);
        User::updateAll(['updated_at' => 1, 'updated_by' => null], ['id' => $target->id]);
        $target->refresh();
        Yii::$app->user->setIdentity($actor);
        Yii::$app->request->setBodyParams(['role' => 'staff']);

        (new AdminUserController('admin-user', Yii::$app))->actionAssignRole((int) $target->id);

        $target->refresh();
        self::assertSame(['staff'], array_keys($auth->getRolesByUser($target->id)));
        self::assertSame((int) $actor->id, (int) $target->updated_by);
        self::assertGreaterThan(1, (int) $target->updated_at);
        $updatedAt = $target->updated_at;

        (new AdminUserController('admin-user', Yii::$app))->actionAssignRole((int) $target->id);

        $target->refresh();
        self::assertSame($updatedAt, $target->updated_at);
    }

    public function testAdminUpdateUploadsAndPreservesProfileImage(): void
    {
        $suffix = bin2hex(random_bytes(4));
        Yii::$app->set('authManager', DbManager::class);
        $actor = $this->createUser('image_admin_' . $suffix);
        $target = $this->createUser('image_user_' . $suffix);
        Yii::$app->authManager->assign(Yii::$app->authManager->getRole('admin'), $actor->id);
        Yii::$app->user->setIdentity($actor);
        Yii::$app->request->setScriptUrl('/index.php');
        Yii::$app->request->setBodyParams(['User' => [
            'username' => $target->username,
            'email' => $target->email,
            'full_name' => 'Updated image user',
            'status' => User::STATUS_ACTIVE,
            'imageFile' => '',
        ]]);

        $image = dirname(__DIR__, 3) . '/web/Cafebara_logo.png';
        $previousFiles = $_FILES;
        try {
            $_FILES = ['User' => [
                'name' => ['imageFile' => 'photo.png'],
                'type' => ['imageFile' => 'image/png'],
                'tmp_name' => ['imageFile' => $image],
                'error' => ['imageFile' => UPLOAD_ERR_OK],
                'size' => ['imageFile' => filesize($image)],
            ]];
            UploadedFile::reset();
            $controller = new AdminUserController('admin-user', Yii::$app);
            Yii::$app->controller = $controller;
            $controller->actionUpdate((int) $target->id);
            $target->refresh();
            self::assertSame('Updated image user', $target->full_name);
            self::assertSame('photo.png', $target->image_name);
            self::assertSame('image/png', $target->image_mime);
            self::assertNotEmpty(User::find()->select('image_data')->where(['id' => $target->id])->scalar());

            $_FILES = [];
            UploadedFile::reset();
            $controller->actionUpdate((int) $target->id);
            $target->refresh();
            self::assertSame('photo.png', $target->image_name);
            self::assertNotEmpty(User::find()->select('image_data')->where(['id' => $target->id])->scalar());
        } finally {
            $_FILES = $previousFiles;
            UploadedFile::reset();
        }
    }

    private function createUser(string $username): User
    {
        $user = new User([
            'username' => $username,
            'email' => $username . '@audit.test',
            'full_name' => $username,
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->setPassword('AuditRole123!');
        $user->generateAuthKey();
        self::assertTrue($user->save(), json_encode($user->getErrors()));

        return $user;
    }
}
