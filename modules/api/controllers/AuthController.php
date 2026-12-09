<?php

declare(strict_types=1);

namespace app\modules\api\controllers;

use app\models\ChangePasswordForm;
use app\models\DeactivateForm;
use app\models\LoginForm;
use app\models\ProfileForm;
use app\models\RegisterForm;
use app\models\User;
use app\modules\api\models\ApiToken;
use app\services\ActivityLogger;
use app\services\RegistrationService;
use app\services\UserImageService;
use Yii;
use yii\filters\AccessControl;
use yii\web\Response;
use yii\web\UploadedFile;

final class AuthController extends ApiController
{
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        $behaviors['authenticator']['except'] = ['login', 'register'];
        $behaviors['access'] = [
            'class' => AccessControl::class,
            'rules' => [
                ['actions' => ['login', 'register'], 'allow' => true, 'roles' => ['?', '@']],
                [
                    'actions' => ['logout', 'profile', 'profile-image', 'update-profile', 'change-password', 'deactivate'],
                    'allow' => true,
                    'roles' => ['@'],
                ],
            ],
        ];

        return $behaviors;
    }

    protected function verbs(): array
    {
        return [
            'login' => ['POST'],
            'register' => ['POST'],
            'logout' => ['POST'],
            'profile' => ['GET'],
            'profile-image' => ['GET'],
            'update-profile' => ['PATCH', 'POST'],
            'change-password' => ['POST'],
            'deactivate' => ['POST'],
        ];
    }

    public function actionLogin(): array
    {
        $form = new LoginForm(Yii::$app->security);
        $form->load(Yii::$app->request->getBodyParams(), '');
        if (!$form->validate()) {
            $message = (string) ($form->getFirstErrors()[array_key_first($form->getFirstErrors())] ?? 'Invalid credentials.');
            $this->fail(401, 'invalid_credentials', $message, ['credentials' => array_values($form->getFirstErrors())]);
        }

        $user = $form->getUser();
        if ($this->isCustomerApp() && !$this->isCustomerAccount((int) $user->id)) {
            $this->fail(403, 'customer_only', 'This app is for customer accounts only.');
        }
        $form->clearFailedAttempts();
        ActivityLogger::setActorId($user->getId());
        return $this->ok($this->tokenPayload($user));
    }

    public function actionRegister(): array
    {
        $form = new RegisterForm();
        $form->load(Yii::$app->request->getBodyParams(), '');
        $form->imageFile = UploadedFile::getInstanceByName('imageFile');
        if (!$form->validate()) {
            $this->fail(422, 'validation_failed', 'Please correct the errors below.', $form->getErrors());
        }

        $user = (new RegistrationService())->register($form);
        if ($user->hasErrors()) {
            $this->fail(422, 'registration_failed', 'We could not create your account.', $user->getErrors());
        }

        ActivityLogger::setActorId((int) $user->id);
        return $this->ok($this->tokenPayload($user));
    }

    /**
     * @return array{token: string, token_type: string, expires_in: int, expires_at: int}
     */
    private function tokenPayload(User $user): array
    {
        $issued = ApiToken::issue((int) $user->id);

        return [
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_in' => ApiToken::TTL_SECONDS,
            'expires_at' => $issued['expires_at'],
        ];
    }

    public function actionLogout(): array
    {
        $header = (string) Yii::$app->request->getHeaders()->get('Authorization', '');
        if (preg_match('/^Bearer\s+(.+)$/', $header, $matches) === 1) {
            ApiToken::revoke($matches[1]);
        }

        return $this->ok(['revoked' => true]);
    }

    public function actionProfile(): array
    {
        return $this->ok($this->profilePayload($this->currentUser()));
    }

    public function actionProfileImage(): Response
    {
        $user = User::find()->select(['image_data', 'image_mime'])->where(['id' => $this->currentUser()->id])->one();
        if ($user === null || $user->image_data === null || $user->image_data === '') {
            $this->fail(404, 'not_found', 'Profile photo not found.');
        }

        $image = $user->image_data;
        if (is_resource($image)) {
            $image = stream_get_contents($image);
            if ($image === false) {
                throw new \RuntimeException('Unable to read profile image.');
            }
        }

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', $user->image_mime ?: 'application/octet-stream');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->data = $image;

        return $response;
    }

    public function actionUpdateProfile(): array
    {
        $user = $this->currentUser();
        $form = new ProfileForm();
        $form->load(Yii::$app->request->getBodyParams(), '');
        $form->imageFile = UploadedFile::getInstanceByName('imageFile');
        if (!$form->validate()) {
            $this->fail(422, 'validation_failed', 'Please correct the errors below.', $form->getErrors());
        }

        $user->full_name = $form->fullName;
        $user->username = $form->username;
        $user->email = $form->email;
        UserImageService::apply($user, $form->imageFile);
        $attributes = ['full_name', 'username', 'email', 'updated_at', 'updated_by'];
        if ($form->imageFile !== null) {
            $attributes = array_merge($attributes, ['image_data', 'image_mime', 'image_name']);
        }

        if (!$user->save(false, $attributes)) {
            Yii::error("Could not update profile for user ID {$user->id}.", __METHOD__);
            $this->fail(500, 'internal_error', 'Your profile could not be updated.');
        }

        return $this->ok($this->profilePayload($user));
    }

    public function actionChangePassword(): array
    {
        $user = $this->currentUser();
        $form = new ChangePasswordForm($user);
        $form->load(Yii::$app->request->getBodyParams(), '');
        if (!$form->validate()) {
            $this->fail(422, 'validation_failed', 'Please correct the errors below.', $form->getErrors());
        }

        $user->setPassword($form->newPassword);
        $user->generateAuthKey();
        if (!$user->save(false, ['password_hash', 'auth_key', 'updated_at', 'updated_by'])) {
            Yii::error("Could not change password for user ID {$user->id}.", __METHOD__);
            $this->fail(500, 'internal_error', 'Your password could not be changed.');
        }
        ApiToken::revokeAllForUser((int) $user->id);

        return $this->ok(['changed' => true]);
    }

    public function actionDeactivate(): array
    {
        $user = $this->currentUser();
        $form = new DeactivateForm($user);
        $form->load(Yii::$app->request->getBodyParams(), '');
        if (!$form->validate()) {
            $this->fail(422, 'validation_failed', 'Please correct the errors below.', $form->getErrors());
        }

        $user->status = User::STATUS_DISABLED;
        if (!$user->save(false, ['status', 'updated_at', 'updated_by'])) {
            Yii::error("Could not deactivate account for user ID {$user->id}.", __METHOD__);
            $this->fail(500, 'internal_error', 'Your account could not be deactivated.');
        }
        ApiToken::revokeAllForUser((int) $user->id);

        return $this->ok(['deactivated' => true]);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Yii::$app->user->identity;

        return $user;
    }

    /**
     * @return array{id: int, username: string, email: string, full_name: string, status: int, image_url: string|null}
     */
    private function profilePayload(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'full_name' => $user->full_name,
            'status' => (int) $user->status,
            'image_url' => $user->getImageUrl(),
        ];
    }
}
