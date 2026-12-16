<?php

declare(strict_types=1);

/**
 * LiteCart does not load Composer's autoloader for add-ons that are copied
 * into a store, so the add-on registers its own PSR-4 loader. Include this
 * file once from any LiteCart page, module, vMod snippet, or admin app that
 * uses the add-on classes.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'LiteCartDigitalGoods\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
