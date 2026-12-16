<?php

declare(strict_types=1);

return $app_config = [
    'name' => language::translate('title_digital_goods', 'Digital Goods'),
    'default' => 'products',
    'priority' => 56,
    'theme' => [
        'color' => '#7c3aed',
        'icon' => 'fa-download',
    ],
    'menu' => [
        [
            'title' => language::translate('title_digital_goods_products', 'Products'),
            'doc' => 'products',
        ],
        [
            'title' => language::translate('title_digital_goods_orders', 'Orders'),
            'doc' => 'orders',
        ],
        [
            'title' => language::translate('title_digital_goods_settings', 'Settings'),
            'doc' => 'settings',
        ],
    ],
    'docs' => [
        'products' => 'products.inc.php',
        'orders' => 'orders.inc.php',
        'settings' => 'settings.inc.php',
    ],
];
