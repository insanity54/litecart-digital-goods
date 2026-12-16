<?php

declare(strict_types=1);

class url_digital_goods
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function routes(): array
    {
        return [
            [
                'pattern' => '#^digital_goods/download$#',
                'page' => 'digital_goods/download',
                'params' => '',
                'options' => [
                    'redirect' => false,
                ],
            ],
            [
                'pattern' => '#^digital_goods/cron$#',
                'page' => 'digital_goods/cron',
                'params' => '',
                'options' => [
                    'redirect' => false,
                ],
            ],
        ];
    }
}
