<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/services/Navigation.php';
require_once dirname(__DIR__) . '/modules/api/Module.php';
$mailDsn = trim((string) ($_ENV['MAIL_DSN'] ?? $_SERVER['MAIL_DSN'] ?? ''));
$mailer = [
    'class' => \yii\symfonymailer\Mailer::class,
    'viewPath' => '@app/mail',
    'useFileTransport' => $mailDsn === '',
];
if ($mailDsn !== '') {
    $mailer['transport'] = ['dsn' => $mailDsn];
}

$config = [
    'id' => 'basic',
    'name' => 'Cafébara',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log', \app\services\ActivityLogger::class],
    'container' => [
        'singletons' => [
            \yii\mail\MailerInterface::class => [
                ...$mailer,
            ],
        ],
    ],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'components' => [
        'authManager' => [
            'class' => \yii\rbac\DbManager::class,
        ],
        'request' => [
            // Signs cookies; set COOKIE_VALIDATION_KEY in .env. Yii refuses to start if it is empty.
            'cookieValidationKey' => (string) ($_ENV['COOKIE_VALIDATION_KEY'] ?? $_SERVER['COOKIE_VALIDATION_KEY'] ?? ''),
            'parsers' => [
                'application/json' => \yii\web\JsonParser::class,
            ],
            // Behind a TLS proxy (Render) trust only the scheme header, so links and cookies use https.
            // X-Forwarded-For stays untrusted: clients could fake it to dodge the login throttle.
            'trustedHosts' => ($_ENV['TRUST_PROXY'] ?? '') === '1'
                ? ['0.0.0.0/0' => ['X-Forwarded-Proto'], '::/0' => ['X-Forwarded-Proto']]
                : [],
        ],
        // Sessions in the database survive restarts on hosts with a throwaway disk.
        'session' => [
            'class' => \yii\web\DbSession::class,
        ],
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
        'formatter' => [
            'class' => \yii\i18n\Formatter::class,
            'locale' => 'en_PH',
            'currencyCode' => 'PHP',
            'timeZone' => 'Asia/Manila',
            'datetimeFormat' => 'php:M j, Y g:i A',
        ],
        'user' => [
            'class' => \app\services\SessionUser::class,
            'identityClass' => \app\models\User::class,
            'enableAutoLogin' => true,
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'mailer' => $mailer,
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => \yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,

        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => array_merge(
                \app\services\Navigation::urlRules(),
                \app\modules\api\Module::urlRules(),
            ),
        ],

    ],
    'modules' => [
        'api' => ['class' => \app\modules\api\Module::class],
    ],
    'params' => $params,
];

if (YII_ENV_DEV) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => \yii\debug\Module::class,
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => \yii\gii\Module::class,
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];
}

return $config;
