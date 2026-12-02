<?php

declare(strict_types=1);

namespace app\services;

use app\models\User;
use yii\web\BadRequestHttpException;
use yii\web\UploadedFile;

final class UserImageService
{
    public static function apply(User $user, ?UploadedFile $file): void
    {
        if ($file === null) {
            return;
        }

        $imageData = file_get_contents($file->tempName);
        if ($imageData === false) {
            throw new BadRequestHttpException('Profile image could not be read.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->tempName);
        if (!is_string($mime) || $mime === '') {
            throw new BadRequestHttpException('Profile image type could not be detected.');
        }

        $user->image_data = $imageData;
        $user->image_mime = $mime;
        $user->image_name = $file->name;
    }
}
