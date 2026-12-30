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

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/classes/FenaBankAccountHelper.php';

use Fena\PaymentSDK\Connection;
use Fena\PaymentSDK\Error;
use Fena\PaymentSDK\Payment;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

class Fenatoolkit extends PaymentModule
{
    public function __construct()
    {
        $this->name = 'fenatoolkit';
        $this->module_key = 'ea2306e500262e5bc4b35e4bb0be873a';
        $this->author = 'Fena';
        $this->version = '2.2.0';
        $this->bootstrap = true;
        $this->tab = 'payments_gateways';
        $this->displayName = $this->l('Fena Payments for Business Toolkit');
        $this->description = $this->l('Pay by Bank via Fena — UK and European currencies');
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        parent::__construct();
    }

    public function install()
    {
        $installed = parent::install()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayPaymentReturn')
            && $this->registerHook('paymentOptions');

        // Best-effort: do not fail module install if status creation has an issue
        if ($installed) {
            $this->installOrderStates();
        }

        return (bool) $installed;
    }

    public function uninstall()
    {
        return parent::uninstall();
    }

    /**
     * Create "Awaiting Fena payment" status (same pattern as PayPal / Braintree on this shop).
     * Safe to call repeatedly. Never throws — falls back silently on failure.
     *
     * @return bool
     */
    public function installOrderStates()
    {
        try {
            $existingId = (int) Configuration::get('FENA_OS_PENDING');
            if ($existingId) {
                $existing = new OrderState($existingId);
                if (Validate::isLoadedObject($existing)) {
                    return true;
                }
            }

            $orderState = new OrderState();
            $orderState->name = [];
            foreach (Language::getLanguages(false) as $language) {
                $orderState->name[(int) $language['id_lang']] = 'Awaiting Fena payment';
            }
            $orderState->module_name = $this->name;
            $orderState->color = '#4169E1';
            $orderState->send_email = false;
            $orderState->hidden = false;
            $orderState->delivery = false;
            $orderState->logable = false;
            $orderState->invoice = false;
            $orderState->paid = false;
            $orderState->pdf_invoice = false;
            $orderState->pdf_delivery = false;
            $orderState->shipped = false;
            $orderState->unremovable = false;
            $orderState->deleted = false;

            if (!$orderState->add()) {
                $this->logFena('Could not create Awaiting Fena payment status', 2);

                return false;
            }

            Configuration::updateValue('FENA_OS_PENDING', (int) $orderState->id);
            $this->logFena('Created order status Awaiting Fena payment (ID ' . (int) $orderState->id . ')', 1);

            return true;
        } catch (Exception $e) {
            $this->logFena('Order status creation failed: ' . $e->getMessage(), 2);

            return false;
        }
    }

    public function hookDisplayPaymentReturn()
    {
        $this->context->smarty->assign([]);

        return $this->display(__FILE__, 'views/templates/hook/return.tpl');
    }

    public function hookPaymentOptions()
    {
        $currencyCode = FenaBankAccountHelper::getCartCurrencyCode($this->context->cart);
        if (!FenaBankAccountHelper::isAvailableForCurrency($currencyCode)) {
            return [];
        }

        $mode = FenaBankAccountHelper::getMode();
        $info = 'Pay instantly via online bank transfer';
        if ($mode === FenaBankAccountHelper::MODE_EUR) {
            $info = 'Pay instantly via online bank transfer – Supports EU banks (EUR)';
        } elseif ($mode === FenaBankAccountHelper::MODE_AUTO) {
            $info = 'Pay instantly via online bank transfer – Supports UK and EU banks';
        } else {
            $info = 'Pay instantly via online bank transfer – Supports most UK banks';
        }

        $fena = new PaymentOption();
        $fena->setModuleName($this->name)
            ->setCallToActionText($this->l('Pay by Bank'))
            ->setAdditionalInformation($info)
            ->setLogo(Media::getMediaPath(_PS_MODULE_DIR_ . $this->name . '/views/img/payment.svg'))
            ->setAction($this->context->link->getModuleLink($this->name, 'payment'));

        return [$fena];
    }

    public function hookDisplayHeader($params = [])
    {
        // Only run on front office - admin/Symfony controllers may not have addCSS/addJS
        if (!isset($this->context->controller->controller_type) || $this->context->controller->controller_type !== 'front') {
            return;
        }
        $ctrl = $this->context->controller;
        if (!method_exists($ctrl, 'addCSS') || !method_exists($ctrl, 'addJS')) {
            return;
        }

        $cssPath = $this->_path . 'views/css/Fenatoolkit.css';
        if (!file_exists(_PS_MODULE_DIR_ . $this->name . '/views/css/Fenatoolkit.css')) {
            $cssPath = $this->_path . 'views/css/fenatoolkit.css';
        }
        $jsPath = $this->_path . 'views/js/fenaToolkit.js';

        $ctrl->addCSS([$cssPath]);
        $ctrl->addJS([$jsPath]);
    }

    public function hookHeader($params = [])
    {
        return $this->hookDisplayHeader($params);
    }

    public function getContent()
    {
        $confirmation = '';
        $errorMessage = '';

        // Create Fena pending status for shops that already had the module installed
        $this->installOrderStates();

        if (Tools::isSubmit('fenaClient')) {
            $clientId = trim((string) Tools::getValue('clientId'));
            $clientSecret = trim((string) Tools::getValue('clientSecret'));
            $mode = (string) Tools::getValue('currency_mode', FenaBankAccountHelper::MODE_UK);
            $enabledRaw = (string) Tools::getValue('enabled_currencies', '');
            $enabled = json_decode($enabledRaw, true);
            if (!is_array($enabled)) {
                $enabled = [];
            }
            $accounts = [];
            $names = [];
            foreach (FenaBankAccountHelper::ADMIN_CURRENCIES as $code) {
                $key = strtolower($code);
                $accounts[$code] = trim((string) Tools::getValue('bank_' . $key));
                $names[$code] = trim((string) Tools::getValue('bank_' . $key . '_name'));
            }

            $validationError = FenaBankAccountHelper::validateSettings($clientId, $clientSecret, $mode, $enabled, $accounts);
            if ($validationError !== null) {
                $errorMessage = $this->l($validationError);
            } else {
                $bankAccounts = FenaBankAccountHelper::buildMapJson($accounts);
                $legacyBankId = !empty($accounts['GBP']) ? $accounts['GBP'] : ((string) reset($accounts) ?: '');
                if ($mode === FenaBankAccountHelper::MODE_EUR) {
                    foreach (FenaBankAccountHelper::EU_CURRENCIES as $code) {
                        if (!empty($accounts[$code])) {
                            $legacyBankId = $accounts[$code];
                            break;
                        }
                    }
                }

                Configuration::updateValue('FENA_CLIENTID', $clientId);
                Configuration::updateValue('FENA_CLIENTSECRET', $clientSecret);
                Configuration::updateValue('FENA_CURRENCY_MODE', $mode);
                Configuration::updateValue('FENA_ENABLED_CURRENCIES', json_encode(array_values($enabled)));
                foreach (FenaBankAccountHelper::ADMIN_CURRENCIES as $code) {
                    Configuration::updateValue('FENA_BANK_' . $code, $accounts[$code]);
                    Configuration::updateValue('FENA_BANK_' . $code . '_NAME', $names[$code]);
                }
                Configuration::updateValue('FENA_BANK_ACCOUNTS', $bankAccounts);
                Configuration::updateValue('FENA_BANK_ID', $legacyBankId);
                $confirmation = $this->l('Settings updated');
            }
        }

        $legacyBankId = (string) Configuration::get('FENA_BANK_ID');
        $currencyMode = (string) Configuration::get('FENA_CURRENCY_MODE');
        if ($currencyMode === '') {
            $currencyMode = FenaBankAccountHelper::MODE_UK;
        }

        $accounts = FenaBankAccountHelper::getBankAccountsMap();
        if (empty($accounts['GBP']) && $legacyBankId !== '') {
            $accounts['GBP'] = $legacyBankId;
        }
        $enabled = FenaBankAccountHelper::getEnabledCurrencies();
        if ($enabled === []) {
            $enabled = $currencyMode === FenaBankAccountHelper::MODE_EUR ? ['EUR'] : ['GBP'];
        }
        $currencyMeta = [
            'GBP' => ['name' => 'British Pound', 'region' => 'United Kingdom'],
            'EUR' => ['name' => 'Euro', 'region' => 'Eurozone'],
            'SEK' => ['name' => 'Swedish Krona', 'region' => 'Sweden'],
            'CZK' => ['name' => 'Czech Koruna', 'region' => 'Czech Republic'],
            'RON' => ['name' => 'Romanian Leu', 'region' => 'Romania'],
            'PLN' => ['name' => 'Polish Złoty', 'region' => 'Poland'],
            'HUF' => ['name' => 'Hungarian Forint', 'region' => 'Hungary'],
            'DKK' => ['name' => 'Danish Krone', 'region' => 'Denmark'],
        ];
        $cards = [];
        foreach (FenaBankAccountHelper::ADMIN_CURRENCIES as $code) {
            $meta = $currencyMeta[$code];
            $cards[$code] = [
                'id' => isset($accounts[$code]) ? $accounts[$code] : '',
                'name' => (string) Configuration::get('FENA_BANK_' . $code . '_NAME'),
                'enabled' => in_array($code, $enabled, true),
                'meta_name' => $meta['name'],
                'meta_region' => $meta['region'],
            ];
        }

        $ssl = (bool) Configuration::get('PS_SSL_ENABLED');
        $webhookUrl = $this->context->link->getModuleLink($this->name, 'webhook', [], $ssl);
        $redirectUrl = $this->context->link->getModuleLink($this->name, 'Notification', [], $ssl);

        $this->context->smarty->assign([
            'module_dir' => $this->_path,
            'logo_url' => $this->_path . 'views/img/fena-logo.svg',
            'support_mail' => 'mailto:support@fena.co?subject=' . rawurlencode('PrestaShop Plugin Support Request'),
            'webhook_url' => $webhookUrl,
            'redirect_url' => $redirectUrl,
            'confirmation' => $confirmation,
            'error_message' => $errorMessage,
            'FENA_CLIENTID' => Configuration::get('FENA_CLIENTID'),
            'FENA_CLIENTSECRET' => Configuration::get('FENA_CLIENTSECRET'),
            'FENA_CURRENCY_MODE' => $currencyMode,
            'FENA_ENABLED_CURRENCIES' => json_encode($enabled),
            'FENA_BANK_ACCOUNTS' => Configuration::get('FENA_BANK_ACCOUNTS') ?: FenaBankAccountHelper::buildMapJson($accounts),
            'FENA_BANK_ID' => $legacyBankId ?: (isset($accounts['GBP']) ? $accounts['GBP'] : ''),
            'fena_currency_cards' => $cards,
            'fena_eu_currencies' => FenaBankAccountHelper::EU_CURRENCIES,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configuration.tpl');
    }

    /**
     * Resolve bank account id for a cart's presentment currency.
     *
     * @param Cart $cart
     *
     * @return array{currency: string, bank_id: string}|null
     */
    public function resolvePaymentBankForCart(Cart $cart)
    {
        $currencyCode = FenaBankAccountHelper::getCartCurrencyCode($cart);
        $mode = FenaBankAccountHelper::getMode();
        $paymentCurrency = FenaBankAccountHelper::resolvePaymentCurrency($mode, $currencyCode);
        if ($paymentCurrency === null) {
            return null;
        }
        if (!in_array($paymentCurrency, FenaBankAccountHelper::getEnabledCurrencies(), true)) {
            return null;
        }

        $map = FenaBankAccountHelper::getBankAccountsMap();
        $bankCurrency = FenaBankAccountHelper::resolveBankCurrency($mode, $currencyCode);
        $bankId = $bankCurrency !== null
            ? FenaBankAccountHelper::resolveBankAccountId($map, $bankCurrency)
            : null;
        if ($bankId === null) {
            return null;
        }

        return [
            'currency' => $paymentCurrency,
            'bank_id' => $bankId,
        ];
    }

    /**
     * @param Cart|int $cart
     *
     * @return string
     */
    public function formatCartAmount($cart)
    {
        if (!($cart instanceof Cart)) {
            $cart = new Cart((int) $cart);
        }

        $total = (float) $cart->getOrderTotal(true, Cart::BOTH);

        return (string) number_format(Tools::ps_round($total, 2), 2, '.', '');
    }

    /**
     * Prefer dedicated "Awaiting Fena payment" status (like PayPal/Braintree on this shop).
     * Fallback order:
     * 1) FENA_OS_PENDING
     * 2) Shop status named "Awaiting Payment" (common custom unpaid status)
     * 3) Official PS unpaid statuses only as last resort
     *
     * @return int
     */
    public function getPendingOrderStateId()
    {
        $this->installOrderStates();

        $fenaPendingId = (int) Configuration::get('FENA_OS_PENDING');
        if ($this->isValidUnpaidOrderState($fenaPendingId)) {
            return $fenaPendingId;
        }

        $awaitingPaymentId = $this->findOrderStateIdByName('Awaiting Payment');
        if ($awaitingPaymentId) {
            return $awaitingPaymentId;
        }

        // Last resort: official PrestaShop unpaid status keys
        foreach ([
            (int) Configuration::get('PS_OS_CHEQUE'),
            (int) Configuration::get('PS_OS_BANKWIRE'),
            (int) Configuration::get('PS_OS_PREPARATION'),
        ] as $stateId) {
            if ($this->isValidUnpaidOrderState($stateId)) {
                return $stateId;
            }
        }

        return 0;
    }

    /**
     * @param int $stateId
     *
     * @return bool
     */
    private function isValidUnpaidOrderState($stateId)
    {
        $stateId = (int) $stateId;
        if (!$stateId) {
            return false;
        }

        $state = new OrderState($stateId);
        if (!Validate::isLoadedObject($state) || (int) $state->deleted) {
            return false;
        }

        // Never use a "paid" status for pending Fena orders
        if ((bool) $state->paid) {
            return false;
        }

        return true;
    }

    /**
     * Find an existing unpaid order status by exact English/admin name.
     *
     * @param string $name
     *
     * @return int
     */
    private function findOrderStateIdByName($name)
    {
        $name = trim((string) $name);
        if ($name === '') {
            return 0;
        }

        $idLang = (int) $this->context->language->id;
        if (!$idLang) {
            $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        }

        $sql = 'SELECT osl.`id_order_state`
            FROM `' . _DB_PREFIX_ . 'order_state_lang` osl
            INNER JOIN `' . _DB_PREFIX_ . 'order_state` os
                ON (os.`id_order_state` = osl.`id_order_state`)
            WHERE osl.`id_lang` = ' . (int) $idLang . '
                AND osl.`name` = "' . pSQL($name) . '"
                AND os.`deleted` = 0
                AND os.`paid` = 0
            ORDER BY osl.`id_order_state` ASC';

        return (int) Db::getInstance()->getValue($sql);
    }

    /**
     * @return int
     */
    public function getPaymentOrderStateId()
    {
        $stateId = (int) Configuration::get('PS_OS_WS_PAYMENT');
        if ($stateId) {
            return $stateId;
        }

        return (int) Configuration::get('PS_OS_PAYMENT');
    }

    /**
     * @param string|null $status
     *
     * @return bool
     */
    public function isPaidStatus($status)
    {
        return in_array(strtolower((string) $status), ['paid', 'completed', 'success'], true);
    }

    /**
     * @param array $data
     *
     * @return string|null
     */
    public function extractTransactionIdFromResponse(array $data)
    {
        if (!empty($data['id'])) {
            return (string) $data['id'];
        }

        if (!empty($data['transaction'])) {
            return (string) $data['transaction'];
        }

        return null;
    }

    /**
     * @param string $message
     * @param int $severity
     * @param int|null $cartId
     */
    public function logFena($message, $severity = 1, $cartId = null)
    {
        PrestaShopLogger::addLog(
            'Fena: ' . $message,
            (int) $severity,
            null,
            'Cart',
            $cartId ? (int) $cartId : null,
            true
        );
    }

    /**
     * @param array $payload
     *
     * @return array
     */
    public function normalizeWebhookPayload(array $payload)
    {
        if (isset($payload['reqData']) && is_array($payload['reqData'])) {
            $payload = $payload['reqData'];
        }

        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload = array_merge($payload, $payload['data']);
        }

        return $payload;
    }

    /**
     * @param int $cartId
     * @param string|null $link
     * @param string|null $hashedId
     *
     * @return string|null
     */
    public function resolveHashedIdForCart($cartId, $link = null, $hashedId = null)
    {
        if (!empty($hashedId)) {
            return (string) $hashedId;
        }

        $fromLink = $this->extractHashedIdFromLink($link);
        if ($fromLink) {
            return $fromLink;
        }

        $stored = Configuration::get('FENA_HASH_' . (int) $cartId);

        return $stored ?: null;
    }

    /**
     * Ensure multistore/webhook requests use the cart's shop context.
     *
     * @param Cart $cart
     */
    public function setShopContextFromCart(Cart $cart)
    {
        if (!Validate::isLoadedObject($cart) || !(int) $cart->id_shop) {
            return;
        }

        if (class_exists('Shop') && method_exists('Shop', 'setContext')) {
            Shop::setContext(Shop::CONTEXT_SHOP, (int) $cart->id_shop);
            $this->context->shop = new Shop((int) $cart->id_shop);
        }
    }

    /**
     *
     * @param int $cartId
     * @param string|null $hashedId
     *
     * @return int Order ID, or 0 on failure
     */
    public function createPendingOrderIfNotExists($cartId, $hashedId = null)
    {
        $cartId = (int) $cartId;
        if (!$cartId) {
            return 0;
        }

        $idOrder = (int) Order::getIdByCartId($cartId);
        if ($idOrder) {
            return $idOrder;
        }

        $cart = new Cart($cartId);
        if (!Validate::isLoadedObject($cart)) {
            $this->logFena('Pending order creation failed: cart not found', 3, $cartId);

            return 0;
        }

        $this->setShopContextFromCart($cart);

        $totalAmount = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $currencyId = (int) ($cart->id_currency ?: Configuration::get('PS_CURRENCY_DEFAULT'));
        $pendingStateId = $this->getPendingOrderStateId();

        if (!$pendingStateId) {
            $this->logFena('Pending order creation failed: no pending order state configured', 3, $cartId);

            return 0;
        }

        $transactionId = $hashedId ? 'fena-pending-' . $hashedId : 'fena-pending-' . $cartId;

        try {
            $this->validateOrder(
                $cartId,
                $pendingStateId,
                $totalAmount,
                $this->displayName,
                null,
                ['transaction_id' => $transactionId],
                $currencyId,
                false,
                $cart->secure_key
            );
        } catch (Exception $e) {
            $this->logFena('Pending validateOrder exception: ' . $e->getMessage(), 3, $cartId);

            return 0;
        }

        $idOrder = (int) Order::getIdByCartId($cartId);
        if ($idOrder) {
            $this->logFena('Pending order created (ID ' . $idOrder . ')', 1, $cartId);
        } else {
            $this->logFena('Pending validateOrder ran but no order was found for cart', 3, $cartId);
        }

        return $idOrder;
    }

    /**
     * Mark an existing order as paid, or create a paid order if none exists yet.
     *
     * @param int $cartId
     * @param string $transactionId
     *
     * @return int Order ID, or 0 on failure
     */
    public function confirmOrderPayment($cartId, $transactionId)
    {
        $cartId = (int) $cartId;
        if (!$cartId || !$transactionId) {
            return 0;
        }

        $orderId = (int) Order::getIdByCartId($cartId);
        if (!$orderId) {
            return $this->createOrderFromPaymentIfNotExists($cartId, $transactionId);
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return 0;
        }

        $paidStateId = $this->getPaymentOrderStateId();
        if ((int) $order->current_state === $paidStateId) {
            $this->updateOrderTransactionId($order, $transactionId);

            return $orderId;
        }

        $history = new OrderHistory();
        $history->id_order = $orderId;
        $history->id_employee = 0;
        $history->changeIdOrderState($paidStateId, $order);

        if (!$history->addWithemail(true)) {
            $this->logFena('Failed to update order state to paid (ID ' . $orderId . ')', 3, $cartId);

            return 0;
        }

        $this->updateOrderTransactionId($order, $transactionId);
        $this->logFena('Order marked as paid (ID ' . $orderId . ')', 1, $cartId);

        return $orderId;
    }

    /**
     * Cancel a pending order when payment is rejected.
     *
     * @param int $cartId
     *
     * @return bool
     */
    public function cancelPendingOrder($cartId)
    {
        $orderId = (int) Order::getIdByCartId((int) $cartId);
        if (!$orderId) {
            return false;
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return false;
        }

        $paidStateId = $this->getPaymentOrderStateId();
        if ((int) $order->current_state === $paidStateId) {
            return false;
        }

        $cancelStateId = (int) Configuration::get('PS_OS_CANCELED');
        if (!$cancelStateId) {
            return false;
        }

        $history = new OrderHistory();
        $history->id_order = $orderId;
        $history->id_employee = 0;
        $history->changeIdOrderState($cancelStateId, $order);

        return (bool) $history->addWithemail(true);
    }

    /**
     * @param Order $order
     * @param string $transactionId
     */
    private function updateOrderTransactionId(Order $order, $transactionId)
    {
        if (method_exists('OrderPayment', 'getByOrderReference')) {
            $payments = OrderPayment::getByOrderReference($order->reference);
            if (is_array($payments) && count($payments)) {
                $payment = $payments[0];
                $payment->transaction_id = pSQL($transactionId);
                $payment->save();

                return;
            }
        }

        $payments = $order->getOrderPaymentCollection();
        if (!$payments || !$payments->count()) {
            return;
        }

        $payment = $payments->getFirst();
        if ($payment) {
            $payment->transaction_id = pSQL($transactionId);
            $payment->save();
        }
    }

    /**
     * Create a PrestaShop order for a paid Fena transaction if one does not already exist.
     *
     * @param int $cartId
     * @param string $transactionId
     * @param float|null $totalAmount
     *
     * @return int Order ID, or 0 on failure
     */
    public function createOrderFromPaymentIfNotExists($cartId, $transactionId, $totalAmount = null)
    {
        $cartId = (int) $cartId;
        if (!$cartId || !$transactionId) {
            $this->logFena('Order creation skipped: missing cart or transaction ID', 2, $cartId);

            return 0;
        }

        $idOrder = (int) Order::getIdByCartId($cartId);
        if ($idOrder) {
            return $this->confirmOrderPayment($cartId, $transactionId);
        }

        $cart = new Cart($cartId);
        if (!Validate::isLoadedObject($cart)) {
            $this->logFena('Order creation failed: cart not found', 3, $cartId);

            return 0;
        }

        $this->setShopContextFromCart($cart);

        if ($totalAmount === null) {
            $totalAmount = (float) $cart->getOrderTotal(true, Cart::BOTH);
        }

        $currencyId = (int) ($cart->id_currency ?: Configuration::get('PS_CURRENCY_DEFAULT'));
        $orderStateId = $this->getPaymentOrderStateId();

        if (!$orderStateId) {
            $this->logFena('Order creation failed: no payment order state configured', 3, $cartId);

            return 0;
        }

        try {
            $this->validateOrder(
                $cartId,
                $orderStateId,
                $totalAmount,
                $this->displayName,
                null,
                ['transaction_id' => $transactionId],
                $currencyId,
                false,
                $cart->secure_key
            );
        } catch (Exception $e) {
            $this->logFena('validateOrder exception: ' . $e->getMessage(), 3, $cartId);

            return 0;
        }

        $idOrder = (int) Order::getIdByCartId($cartId);
        if ($idOrder) {
            $this->logFena('Order created successfully (ID ' . $idOrder . ')', 1, $cartId);
        } else {
            $this->logFena('validateOrder ran but no order was found for cart', 3, $cartId);
        }

        return $idOrder;
    }

    /**
     * Extract the hashed payment ID from a Fena payment link.
     *
     * @param string|null $link
     *
     * @return string|null
     */
    public function extractHashedIdFromLink($link)
    {
        if (empty($link)) {
            return null;
        }

        if (preg_match('/[?&]p=([^&]+)/', $link, $matches)) {
            return $matches[1];
        }

        $pos = strpos($link, '=');
        if ($pos !== false) {
            return substr($link, $pos + 1);
        }

        return null;
    }

    /**
     * Resolve cart ID from Fena redirect / webhook parameters.
     *
     * @return int
     */
    public function resolveCartIdFromRequest()
    {
        foreach (['order_id', 'reference', 'cart_id'] as $key) {
            $value = (int) Tools::getValue($key);
            if ($value) {
                return $value;
            }
        }

        return 0;
    }

    /**
     * Verify a Fena payment via the API and confirm the PrestaShop order when paid.
     *
     * @param int $cartId
     * @param string $hashedId
     * @param string|null $webhookStatus Optional status from the webhook payload
     *
     * @return int Order ID, or 0 on failure / not paid
     */
    public function verifyAndConfirmOrderFromHashedId($cartId, $hashedId, $webhookStatus = null)
    {
        $cartId = (int) $cartId;
        if (!$cartId || !$hashedId) {
            $this->logFena('Verification skipped: missing cart or hashed ID', 2, $cartId);

            return 0;
        }

        $existingOrderId = (int) Order::getIdByCartId($cartId);
        $paidStateId = $this->getPaymentOrderStateId();
        if ($existingOrderId) {
            $existingOrder = new Order($existingOrderId);
            if (Validate::isLoadedObject($existingOrder) && (int) $existingOrder->current_state === $paidStateId) {
                return $existingOrderId;
            }
        }

        $connection = Connection::createConnection(
            Configuration::get('FENA_CLIENTID'),
            Configuration::get('FENA_CLIENTSECRET')
        );
        if ($connection instanceof Error) {
            $this->logFena('Verification failed: API connection error', 3, $cartId);

            return 0;
        }

        $cart = new Cart($cartId);
        if (!Validate::isLoadedObject($cart)) {
            $this->logFena('Verification failed: cart not found', 3, $cartId);

            return 0;
        }

        $amount = $this->formatCartAmount($cart);
        $resolved = $this->resolvePaymentBankForCart($cart);
        $bankId = $resolved ? $resolved['bank_id'] : (string) (Configuration::get('FENA_BANK_ID') ?: '');
        $payment = Payment::createPayment(
            $connection,
            $amount,
            (string) $cartId,
            $bankId
        );
        if ($payment instanceof Error) {
            $this->logFena('Verification failed: invalid payment amount (' . $amount . ')', 3, $cartId);

            return 0;
        }

        $serverData = $payment->checkStatusByHashedId($hashedId);
        if ($serverData instanceof Error || empty($serverData['data'])) {
            $this->logFena('Verification failed: could not fetch payment status from Fena API', 3, $cartId);

            return $existingOrderId;
        }

        $paymentData = $serverData['data'];
        $status = isset($paymentData['status']) ? $paymentData['status'] : $webhookStatus;
        if ($webhookStatus !== null && isset($paymentData['status']) && $paymentData['status'] !== $webhookStatus) {
            $status = $paymentData['status'];
        }

        if (!$this->isPaidStatus($status)) {
            $this->logFena('Payment not paid yet (status: ' . $status . ')', 1, $cartId);

            return $existingOrderId;
        }

        $transactionId = $this->extractTransactionIdFromResponse($paymentData);
        if (!$transactionId) {
            $this->logFena('Verification failed: no transaction ID in Fena response', 3, $cartId);

            return $existingOrderId;
        }

        return $this->confirmOrderPayment(
            $cartId,
            $transactionId
        );
    }

    /**
     * @deprecated Use verifyAndConfirmOrderFromHashedId()
     *
     * @param int $cartId
     * @param string $hashedId
     * @param string|null $webhookStatus
     *
     * @return int
     */
    public function verifyAndCreateOrderFromHashedId($cartId, $hashedId, $webhookStatus = null)
    {
        return $this->verifyAndConfirmOrderFromHashedId($cartId, $hashedId, $webhookStatus);
    }

    /**
     * Remove the per-cart hashed payment ID after checkout completes.
     *
     * @param int $cartId
     */
    public function clearCartPaymentHash($cartId)
    {
        Configuration::deleteByName('FENA_HASH_' . (int) $cartId);
    }

    /**
     * @param int $cartId
     * @param int $orderId
     *
     * @return string
     */
    public function getOrderConfirmationUrl($cartId, $orderId)
    {
        $cart = new Cart((int) $cartId);

        return $this->context->link->getPageLink(
            'order-confirmation',
            Configuration::get('PS_SSL_ENABLED'),
            $this->context->language->id,
            'id_cart=' . (int) $cartId
                . '&id_module=' . (int) $this->id
                . '&id_order=' . (int) $orderId
                . '&key=' . $cart->secure_key
        );
    }
}
