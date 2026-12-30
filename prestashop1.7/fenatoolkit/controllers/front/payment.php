<?php
/**
 * Copyright since 2023 Fena Labs Ltd
 *
 * @author   "Fena <support@fena.co>"
 * @copyright Since 2023 Fena Labs Ltd
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../classes/FenaBankAccountHelper.php';

use Fena\PaymentSDK\Connection;
use Fena\PaymentSDK\DeliveryAddress;
use Fena\PaymentSDK\Error;
use Fena\PaymentSDK\Payment;
use Fena\PaymentSDK\User;

class FenatoolkitPaymentModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        parent::postProcess();

        $cart = $this->context->cart;
        $cartId = (int) $cart->id;

        if (!$cartId || !$cart->id_customer) {
            Tools::redirect($this->context->link->getPageLink('order'));

            return;
        }

        $integrationId = Configuration::get('FENA_CLIENTID');
        $integrationSecret = Configuration::get('FENA_CLIENTSECRET');
        $amount = $this->module->formatCartAmount($cart);

        $resolved = $this->module->resolvePaymentBankForCart($cart);
        if ($resolved === null) {
            $currencyCode = FenaBankAccountHelper::getCartCurrencyCode($cart);
            $this->module->logFena('Payment unavailable for currency ' . $currencyCode, 2, $cartId);
            $this->errors[] = sprintf(
                $this->module->l('Pay by bank is not available for %s.'),
                $currencyCode
            );
            $this->redirectWithNotifications($this->context->link->getPageLink('order'));

            return;
        }

        $bankId = $resolved['bank_id'];
        $paymentCurrency = $resolved['currency'];

        $customer = new Customer($cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
            $this->redirectWithNotifications($this->context->link->getPageLink('order'));

            return;
        }

        $details = $customer->getSimpleAddress($cart->id_address_delivery);
        if (!is_array($details) || empty($details)) {
            $this->errors[] = $this->module->l('Please complete your delivery address before paying.');
            $this->redirectWithNotifications($this->context->link->getPageLink('order'));

            return;
        }

        $redirectUrl = $this->context->link->getModuleLink($this->module->name, 'Notification');

        try {
            $connection = Connection::createConnection($integrationId, $integrationSecret);
            if ($connection instanceof Error) {
                $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
                $this->redirectWithNotifications($this->context->link->getPageLink('order'));

                return;
            }

            $user = User::createUser(
                $customer->email,
                $customer->firstname,
                $customer->lastname,
                isset($details['phone']) ? $details['phone'] : ''
            );
            if ($user instanceof Error) {
                $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
                $this->redirectWithNotifications($this->context->link->getPageLink('order'));

                return;
            }

            $payment = Payment::createPayment(
                $connection,
                $amount,
                (string) $cartId,
                (string) $bankId,
                $redirectUrl
            );
            if ($payment instanceof Error) {
                $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
                $this->redirectWithNotifications($this->context->link->getPageLink('order'));

                return;
            }

            $payment->setCurrency($paymentCurrency);
            $payment->setUser($user);

            $idCountry = !empty($details['id_country']) ? (int) $details['id_country'] : null;
            $countryRaw = !empty($details['country_iso'])
                ? $details['country_iso']
                : (isset($details['country']) ? $details['country'] : 'UK');
            $country = FenaBankAccountHelper::normalizeCountry($countryRaw, $idCountry);

            $deliveryAddress = DeliveryAddress::createDeliveryAddress(
                $details['address1'],
                $details['address2'],
                $details['postcode'],
                $details['city'],
                $country
            );
            if ($deliveryAddress instanceof DeliveryAddress) {
                $payment->setDeliveryAddress($deliveryAddress);
            }

            $url = $payment->process();
            if ($url instanceof Error) {
                $msg = method_exists($url, 'getMessage') ? $url->getMessage() : '';
                $this->module->logFena('Payment process error: ' . $msg, 3, $cartId);
                if (stripos((string) $msg, 'currency') !== false || stripos((string) $msg, 'EU not') !== false) {
                    $this->errors[] = $this->module->l('Pay by bank is not available for this currency in the current environment.');
                } else {
                    $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
                }
                $this->redirectWithNotifications($this->context->link->getPageLink('order'));

                return;
            }

            $hashed = $payment->getHashedId();
            if (!$hashed) {
                $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
                $this->redirectWithNotifications($this->context->link->getPageLink('order'));

                return;
            }

            Configuration::updateValue('FENA_HASH_' . $cartId, $hashed);
            Configuration::updateValue('FENA_CURRENCY_' . $cartId, $paymentCurrency);

            if (!$this->module->createPendingOrderIfNotExists($cartId, $hashed)) {
                PrestaShopLogger::addLog(
                    'Fena: pending order was not created, customer still redirected to Fena (cart ' . $cartId . ')',
                    2,
                    null,
                    'Cart',
                    $cartId
                );
            }
            Tools::redirect($url);
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'Fena payment error: ' . $e->getMessage(),
                3,
                null,
                'Cart',
                $cartId
            );
            $this->errors[] = $this->module->l('Unable to start payment. Please try again or contact support.');
            $this->redirectWithNotifications($this->context->link->getPageLink('order'));
        }
    }
}
