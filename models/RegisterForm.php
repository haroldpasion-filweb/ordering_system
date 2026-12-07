<?php

declare(strict_types=1);

namespace app\models;

use yii\base\Model;
use yii\web\UploadedFile;

/**
 * Class RegisterForm
 * @package app\models
 *
 * @property string $username
 * @property string $email
 * @property string $password
 * @property string $passwordConfirm
 * @property string $fullName
 */
class RegisterForm extends Model
{
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $passwordConfirm = '';
    public string $fullName = '';
    public ?UploadedFile $imageFile = null;

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $scenarios[self::SCENARIO_DEFAULT][] = '!imageFile';

        return $scenarios;
    }

    public function rules(): array
    {
        return [
            [['username', 'email', 'fullName', 'password', 'passwordConfirm'], 'required'],
            [['username', 'email', 'fullName'], 'trim'],
            [['username'], 'string', 'min' => 3, 'max' => 59],
            [['username'], 'unique', 'targetClass' => User::class],

            [['email'], 'string', 'max' => 254],
            [['email'], 'email'],
            [['email'], 'unique', 'targetClass' => User::class],

            [['fullName'], 'string', 'max' => 150],

            [['password'], 'string', 'min' => 12, 'max' => 72],
            [['passwordConfirm'], 'compare', 'compareAttribute' => 'password'],
            [['imageFile'], 'file', 'skipOnEmpty' => true, 'extensions' => ['png', 'jpg', 'jpeg', 'webp', 'gif', 'avif'], 'maxSize' => 3 * 1024 * 1024],
        ];
    }
}
