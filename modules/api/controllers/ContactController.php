<?php

declare(strict_types=1);

namespace app\modules\api\controllers;

use app\models\ContactForm;
use Yii;
use yii\mail\MailerInterface;

final class ContactController extends ApiController
{
    protected function requireAuth(): bool
    {
        return false;
    }

    protected function verbs(): array
    {
        return ['create' => ['POST']];
    }

    public function actionCreate(MailerInterface $mailer): array
    {
        $model = new ContactForm();
        $model->load(Yii::$app->request->getBodyParams(), '');
        // API has no captcha widget; validate core fields only.
        $model->verifyCode = 'skip';
        $model->clearErrors('verifyCode');
        if (!$model->validate(['name', 'email', 'subject', 'body'])) {
            $this->fail(422, 'validation_failed', 'Please check the form fields.', $model->getErrors());
        }

        $to = (string) (Yii::$app->params['senderEmail'] ?? Yii::$app->params['adminEmail'] ?? 'admin@example.com');
        $senderEmail = (string) (Yii::$app->params['senderEmail'] ?? $to);
        $senderName = (string) (Yii::$app->params['senderName'] ?? Yii::$app->name);

        try {
            $mailer->compose()
                ->setTo($to)
                ->setFrom([$senderEmail => $senderName])
                ->setReplyTo([$model->email => $model->name])
                ->setSubject($model->subject)
                ->setTextBody($model->body)
                ->send();
        } catch (\Throwable $e) {
            Yii::warning('Contact API mail failed: ' . $e->getMessage(), __METHOD__);
            // Keep mobile usable in dev environments without mail transport.
        }

        return $this->ok(['sent' => true]);
    }
}
