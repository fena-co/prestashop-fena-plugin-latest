<?php
/**
 * Copyright since 2023 Fena Labs Ltd
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 *  @author   "Fena <support@fena.co>"
 *  @copyright Since 2023 Fena Labs Ltd
 *  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../classes/FenaWebhookSignature.php';

class FenatoolkitWebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $auth = false;
    public $display_header = false;
    public $display_footer = false;

    public function initContent()
    {
        $this->processWebhook();
    }

    public function postProcess()
    {
        $this->processWebhook();
    }

    private function processWebhook()
    {
        static $processed = false;
        if ($processed) {
            return;
        }
        $processed = true;

        $rawBody = Tools::file_get_contents('php://input');
        if (!is_string($rawBody) || $rawBody === '' || !FenaWebhookSignature::verify($rawBody)) {
            $this->module->logFena('Webhook rejected: invalid signature', 2);
            http_response_code(401);
            exit;
        }

        $data = json_decode($rawBody, true);

        if (!is_array($data)) {
            $this->module->logFena('Webhook rejected: invalid JSON body', 2);
            http_response_code(400);
            exit;
        }

        $payload = $this->module->normalizeWebhookPayload($data);

        if (!isset($payload['reference'])) {
            $this->module->logFena('Webhook rejected: missing reference. Body: ' . substr($rawBody, 0, 500), 2);
            http_response_code(400);
            exit;
        }

        $cartId = (int) $payload['reference'];
        if (!$cartId) {
            $this->module->logFena('Webhook rejected: invalid cart reference', 2);
            http_response_code(400);
            exit;
        }

        $cart = new Cart($cartId);
        if (Validate::isLoadedObject($cart)) {
            $this->module->setShopContextFromCart($cart);
        }

        $status = isset($payload['status']) ? $payload['status'] : '';
        $hashedId = $this->module->resolveHashedIdForCart(
            $cartId,
            isset($payload['link']) ? $payload['link'] : null,
            isset($payload['p']) ? $payload['p'] : null
        );

        if (!$hashedId) {
            $this->module->logFena('Webhook rejected: no hashed ID for cart ' . $cartId, 2, $cartId);
            http_response_code(400);
            exit;
        }

        $this->module->logFena('Webhook received (status: ' . $status . ')', 1, $cartId);

        if ($this->module->isPaidStatus($status)) {
            $orderId = $this->module->verifyAndConfirmOrderFromHashedId($cartId, $hashedId, $status);
            if ($orderId) {
                $this->module->clearCartPaymentHash($cartId);
                $this->module->logFena('Webhook order ready (ID ' . $orderId . ')', 1, $cartId);
            }
        } elseif (strtolower((string) $status) === 'rejected') {
            $this->module->cancelPendingOrder($cartId);
            $this->module->clearCartPaymentHash($cartId);
            $this->module->logFena('Payment rejected, pending order cancelled', 1, $cartId);
        }

        http_response_code(200);
        exit;
    }

    /**
     * Allow external POST requests without a PrestaShop front-office token.
     *
     * @return bool
     */
    public function checkAccess()
    {
        return true;
    }
}
