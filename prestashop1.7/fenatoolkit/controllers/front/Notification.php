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

class FenatoolkitNotificationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $auth = false;

    public function postProcess()
    {
        parent::postProcess();

        $cartId = $this->module->resolveCartIdFromRequest();
        $status = Tools::getValue('status');

        if (strtolower((string) $status) === 'rejected') {
            if ($cartId) {
                $this->module->cancelPendingOrder($cartId);
                $this->module->clearCartPaymentHash($cartId);
            }
            Tools::redirect($this->context->link->getPageLink('order'));
        }

        if (!$cartId) {
            $this->module->logFena(
                'Notification: missing cart ID. Params: ' . json_encode($_GET),
                2
            );
            $this->errors[] = $this->module->l('Invalid payment return. Please contact support.');
            $this->redirectWithNotifications($this->context->link->getPageLink('history'));

            return;
        }

        $this->module->logFena('Notification received (status: ' . $status . ')', 1, $cartId);

        $idOrder = (int) Order::getIdByCartId($cartId);
        if ($idOrder) {
            $hashedId = Tools::getValue('p');
            if (!$hashedId) {
                $hashedId = $this->module->resolveHashedIdForCart($cartId);
            }

            if ($hashedId) {
                $confirmedOrderId = $this->module->verifyAndConfirmOrderFromHashedId($cartId, $hashedId, $status);
                if ($confirmedOrderId) {
                    $idOrder = $confirmedOrderId;
                }
            }

            $this->redirectToOrderConfirmation($cartId, $idOrder);

            return;
        }

        // Brief wait for the webhook to confirm payment before falling back to direct API verification.
        $maxAttempts = 8;
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            sleep(1);
            $idOrder = (int) Order::getIdByCartId($cartId);
            if ($idOrder) {
                $this->redirectToOrderConfirmation($cartId, $idOrder);

                return;
            }
        }

        $hashedId = Tools::getValue('p');
        if (!$hashedId) {
            $hashedId = $this->module->resolveHashedIdForCart($cartId);
        }

        if ($hashedId) {
            $idOrder = $this->module->verifyAndConfirmOrderFromHashedId($cartId, $hashedId, $status);
            if ($idOrder) {
                $this->redirectToOrderConfirmation($cartId, $idOrder);

                return;
            }
        }

        $this->module->logFena('Notification: order still not created after fallback', 2, $cartId);
        $this->errors[] = $this->module->l('Your payment is being processed. It may take a few moments to update your order status.');
        $this->redirectWithNotifications($this->context->link->getPageLink('history'));
    }

    /**
     * @param int $cartId
     * @param int $orderId
     */
    private function redirectToOrderConfirmation($cartId, $orderId)
    {
        $this->module->clearCartPaymentHash($cartId);
        Tools::redirect($this->module->getOrderConfirmationUrl($cartId, $orderId));
    }
}
