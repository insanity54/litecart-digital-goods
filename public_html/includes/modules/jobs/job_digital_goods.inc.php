<?php

declare(strict_types=1);

if (!defined('FS_DIR_APP')) {
    return;
}

require_once FS_DIR_APP . 'includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\LiteCart\FulfillmentService;
use LiteCartDigitalGoods\LiteCart\Schema;
use LiteCartDigitalGoods\LiteCart\Settings;
use LiteCartDigitalGoods\Logger;

#[AllowDynamicProperties]
class job_digital_goods
{
    public $id = __CLASS__;
    public $name = 'Digital Goods';
    public $description = 'Retries failed Type 2 personalization webhooks using the incremental backoff schedule and sends delivery emails when they succeed.';
    public $author = 'insanity54';
    public $version = '1.0.0';
    public $website = 'https://github.com/insanity54/litecart-digital-goods';
    public $priority = 0;
    public $settings = [];

    public function process($force, $last_run)
    {
        if (!Settings::isTruthy($this->settings['status'] ?? '0')) {
            return;
        }

        $result = (new FulfillmentService())->processDueWebhooks(50);

        if ($result['processed'] > 0) {
            echo 'Processed ' . $result['processed'] . ' due webhook(s): '
                . $result['delivered'] . ' delivered, '
                . $result['failed'] . ' failed.' . PHP_EOL;
        }
    }

    public function install()
    {
        Schema::ensure();
    }

    public function uninstall()
    {
    }

    public function settings()
    {
        return [
            [
                'key' => 'status',
                'default_value' => '1',
                'title' => language::translate('job_digital_goods:title_status', 'Status'),
                'description' => language::translate('job_digital_goods:description_status', 'Enables or disables processing of due digital goods webhooks.'),
                'function' => 'toggle("e/d")',
            ],
            [
                'key' => 'priority',
                'default_value' => '0',
                'title' => language::translate('job_digital_goods:title_priority', 'Priority'),
                'description' => language::translate('job_digital_goods:description_priority', 'Process this job in the given priority order.'),
                'function' => 'number()',
            ],
        ];
    }
}
