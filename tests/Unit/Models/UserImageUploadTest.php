<?php

declare(strict_types=1);

namespace app\tests\Unit\Models;

use app\models\AdminUserCreateForm;
use app\models\ProfileForm;
use app\models\RegisterForm;
use app\models\User;
use Codeception\Test\Unit;
use yii\web\UploadedFile;

final class UserImageUploadTest extends Unit
{
    public function testFileInputIsNotMassAssignedButRemainsValidated(): void
    {
        $models = [
            new User(['scenario' => User::SCENARIO_ADMIN_PROFILE_UPDATE]),
            new User(),
            new RegisterForm(),
            new AdminUserCreateForm(),
            new ProfileForm(),
        ];

        foreach ($models as $model) {
            self::assertTrue($model->load([$model->formName() => ['imageFile' => '']]));
            self::assertNull($model->imageFile);
            self::assertNotContains('imageFile', $model->safeAttributes());
            self::assertContains('imageFile', $model->activeAttributes());

            $image = dirname(__DIR__, 3) . '/web/Cafebara_logo.png';
            $model->imageFile = new UploadedFile([
                'name' => 'photo.png',
                'tempName' => $image,
                'size' => filesize($image),
                'error' => UPLOAD_ERR_OK,
            ]);
            self::assertTrue($model->validate(['imageFile']), json_encode($model->getErrors()));

            $model->imageFile->name = 'invalid.txt';
            self::assertFalse($model->validate(['imageFile']));
            self::assertArrayHasKey('imageFile', $model->getErrors());
        }
    }
}
