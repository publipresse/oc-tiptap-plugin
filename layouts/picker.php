<?php use Backend\Models\BrandSetting; ?>
<!DOCTYPE html>
<html lang="<?= App::getLocale() ?>" class="no-js <?= BrandSetting::isColorModeAuto() ? 'color-mode-auto' : '' ?>" data-bs-theme="<?= e(BrandSetting::getColorMode()) ?>">
    <head>
        <?= $this->makeLayoutPartial('head') ?>
        <meta name="turbo-visit-control" content="disable">
        <style>
            html, body { height: 100%; margin: 0; }
            body.tiptap-picker { overflow: hidden; }
        </style>
    </head>
    <body class="tiptap-picker">
        <?= Block::placeholder('body') ?>
        <?= $this->makeLayoutPartial('footer') ?>
    </body>
</html>
