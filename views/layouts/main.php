<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var string $content */

use app\widgets\Alert;
use app\widgets\ConfirmModal;
use yii\bootstrap5\Breadcrumbs;
use yii\helpers\Html;

$this->render('_head');
?>
<?php $this->beginPage() ?>
<!doctype html>
<html lang="<?= Html::encode(Yii::$app->language) ?>" data-bs-theme="light">

<head>
    <title><?= Html::encode($this->title ?: Yii::$app->name) ?></title>
    <?php $this->head() ?>
</head>

<body class="d-flex flex-column min-vh-100">
    <?php $this->beginBody() ?>
    <div id="cafebara-splash" aria-hidden="true">
        <img src="<?= Yii::getAlias('@web/Cafebara_logo.png') ?>" alt="" class="cafebara-splash-logo">
    </div>

    <?= $this->render('_public_header') ?>

    <main id="main" class="flex-grow-1" role="main">
        <div class="container">
            <?php if (!empty($this->params['breadcrumbs'])): ?>
                <?= Breadcrumbs::widget(['links' => $this->params['breadcrumbs']]) ?>
            <?php endif ?>

            <?= Alert::widget() ?>
            <?= $content ?>
        </div>
    </main>

    <?= $this->render('_footer') ?>
    <?= $this->render('_mini_cart') ?>

    <?= ConfirmModal::widget() ?>
    <?= $this->render('_session_monitor') ?>
    <script>
    (function () {
      var splash = document.getElementById('cafebara-splash');
      if (!splash) return;
      window.addEventListener('load', function () {
        setTimeout(function () {
          splash.classList.add('is-hidden');
          setTimeout(function () { splash.remove(); }, 400);
        }, 450);
      });
    })();
    </script>

    <?php $this->endBody() ?>
</body>

</html>
<?php $this->endPage() ?>