<?php

declare(strict_types=1);

namespace app\assets;

use yii\web\AssetBundle;

class CafebaraThemeAsset extends AssetBundle
{
    public $basePath = '@webroot';
    public $baseUrl = '@web';

    public $css = [
        'css/cafebara-theme.css',
    ];

    public $js = [
        'js/password-toggle.js',
        'js/mini-cart.js',
        'js/drink-options.js',
    ];
}
