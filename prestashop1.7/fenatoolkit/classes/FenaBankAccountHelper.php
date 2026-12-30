<?php
/**
 * Currency / bank-account helpers for EU + UK payments (PrestaShop).
 * Mirrors WooCommerce BankAccountHelper behaviour.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class FenaBankAccountHelper
{
    const MODE_UK = 'uk';
    const MODE_EUR = 'eur';
    const MODE_AUTO = 'auto';

    const ADMIN_CURRENCIES = ['GBP', 'EUR', 'SEK', 'CZK', 'RON', 'PLN', 'HUF', 'DKK'];
    const EU_CURRENCIES = ['EUR', 'SEK', 'CZK', 'RON', 'PLN', 'HUF', 'DKK'];
    const SUPPORTED_CURRENCIES = ['GBP', 'EUR', 'SEK', 'CZK', 'RON', 'PLN', 'HUF', 'DKK'];

    /**
     * @param array $account
     *
     * @return string
     */
    public static function normalizeCurrency(array $account)
    {
        $currency = isset($account['currency']) ? strtoupper(trim((string) $account['currency'])) : '';

        return $currency !== '' ? $currency : 'GBP';
    }

    /**
     * @return string
     */
    public static function getMode()
    {
        $mode = (string) Configuration::get('FENA_CURRENCY_MODE');
        if (!in_array($mode, [self::MODE_UK, self::MODE_EUR, self::MODE_AUTO], true)) {
            return self::MODE_UK;
        }

        return $mode;
    }

    /**
     * @return array<string,string>
     */
    public static function getBankAccountsMap()
    {
        $map = [];

        $raw = Configuration::get('FENA_BANK_ACCOUNTS');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $currency => $id) {
                    $currency = strtoupper((string) $currency);
                    $id = trim((string) $id);
                    if ($currency !== '' && $id !== '') {
                        $map[$currency] = $id;
                    }
                }
            }
        }

        foreach (self::ADMIN_CURRENCIES as $currency) {
            $id = trim((string) Configuration::get('FENA_BANK_' . $currency));
            if ($id !== '') {
                $map[$currency] = $id;
            }
        }

        if ($map === []) {
            $legacy = trim((string) Configuration::get('FENA_BANK_ID'));
            if ($legacy !== '') {
                $map['GBP'] = $legacy;
            }
        }

        return $map;
    }

    /**
     * @param array<string,string> $accounts
     *
     * @return string
     */
    public static function buildMapJson($accounts)
    {
        if (!is_array($accounts)) {
            $accounts = [];
        }

        $map = [];
        foreach (self::ADMIN_CURRENCIES as $currency) {
            $id = isset($accounts[$currency]) ? trim((string) $accounts[$currency]) : '';
            if ($id !== '') {
                $map[$currency] = $id;
            }
        }

        return json_encode($map);
    }

    /**
     * @return string[]
     */
    public static function getEnabledCurrencies()
    {
        $raw = Configuration::get('FENA_ENABLED_CURRENCIES');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return array_values(array_intersect(
                    self::SUPPORTED_CURRENCIES,
                    array_map('strtoupper', array_map('strval', $decoded))
                ));
            }
        }

        return array_values(array_intersect(
            self::SUPPORTED_CURRENCIES,
            array_keys(self::getBankAccountsMap())
        ));
    }

    /**
     * Presentment currency for create-payment, or null if the gateway should not be offered.
     * Each supported currency uses its own receiver bank.
     *
     * @param string $mode
     * @param string $orderCurrency
     *
     * @return string|null
     */
    public static function resolvePaymentCurrency($mode, $orderCurrency)
    {
        $cur = strtoupper(trim((string) $orderCurrency));
        if ($cur === '') {
            $cur = 'GBP';
        }

        switch ($mode) {
            case self::MODE_UK:
                return $cur === 'GBP' ? 'GBP' : null;
            case self::MODE_EUR:
                return self::isEuPresentmentCurrency($cur) ? $cur : null;
            case self::MODE_AUTO:
                if ($cur === 'GBP' || self::isEuPresentmentCurrency($cur)) {
                    return $cur;
                }

                return null;
            default:
                return $cur === 'GBP' ? 'GBP' : null;
        }
    }

    /**
     * Which configured receiver bank to send as bankAccount: GBP (GB) or EUR (EU).
     *
     * @param string $mode
     * @param string $orderCurrency
     *
     * @return string|null
     */
    public static function resolveBankCurrency($mode, $orderCurrency)
    {
        $payment = self::resolvePaymentCurrency($mode, $orderCurrency);
        if ($payment === null) {
            return null;
        }

        return $payment;
    }

    /**
     * @param string $currency
     *
     * @return bool
     */
    public static function isEuPresentmentCurrency($currency)
    {
        return in_array(strtoupper(trim((string) $currency)), self::EU_CURRENCIES, true);
    }

    /**
     * @param array  $map
     * @param string $bankCurrency GBP or EUR
     *
     * @return string|null
     */
    public static function resolveBankAccountId(array $map, $bankCurrency)
    {
        $cur = strtoupper((string) $bankCurrency);
        if (!isset($map[$cur]) || $map[$cur] === '') {
            return null;
        }

        return (string) $map[$cur];
    }

    /**
     * @param string $orderCurrency
     *
     * @return bool
     */
    public static function isAvailableForCurrency($orderCurrency)
    {
        $currency = strtoupper(trim((string) $orderCurrency));
        if ($currency === '') {
            $currency = 'GBP';
        }
        if (!in_array($currency, self::getEnabledCurrencies(), true)) {
            return false;
        }

        $mode = self::getMode();
        $bank = self::resolveBankCurrency($mode, $currency);
        if ($bank === null) {
            return false;
        }

        $map = self::getBankAccountsMap();

        return self::resolveBankAccountId($map, $bank) !== null;
    }

    /**
     * Resolve ISO currency code for a PrestaShop cart / context currency.
     *
     * @param Cart|null $cart
     *
     * @return string
     */
    public static function getCartCurrencyCode($cart = null)
    {
        $idCurrency = 0;
        if ($cart instanceof Cart && (int) $cart->id_currency) {
            $idCurrency = (int) $cart->id_currency;
        } elseif (isset(Context::getContext()->currency) && Context::getContext()->currency) {
            $idCurrency = (int) Context::getContext()->currency->id;
        }

        if ($idCurrency) {
            $currency = new Currency($idCurrency);
            if (Validate::isLoadedObject($currency) && !empty($currency->iso_code)) {
                return strtoupper((string) $currency->iso_code);
            }
        }

        return 'GBP';
    }

    /**
     * @param string $country
     * @param int|null $idCountry
     *
     * @return string
     */
    public static function normalizeCountry($country, $idCountry = null)
    {
        if ($idCountry) {
            $iso = Country::getIsoById((int) $idCountry);
            if ($iso) {
                $country = $iso;
            }
        }

        $country = trim((string) $country);
        if ($country === '' ) {
            return 'UK';
        }

        if (strlen($country) === 2) {
            $iso = strtoupper($country);

            return $iso === 'GB' ? 'UK' : $iso;
        }

        if (stripos($country, 'united kingdom') !== false || stripos($country, 'great britain') !== false) {
            return 'UK';
        }

        // Best-effort: look up ISO by name in PrestaShop
        if (class_exists('Country')) {
            $idLang = 0;
            if (class_exists('Context') && Context::getContext() && Context::getContext()->language) {
                $idLang = (int) Context::getContext()->language->id;
            }
            $id = (int) Country::getIdByName($idLang ? $idLang : null, $country);
            if ($id) {
                $iso = Country::getIsoById($id);
                if ($iso) {
                    $iso = strtoupper($iso);

                    return $iso === 'GB' ? 'UK' : $iso;
                }
            }
        }

        return 'UK';
    }

    /**
     * Validate settings before save.
     *
     * @param string               $clientId
     * @param string               $clientSecret
     * @param string               $mode
     * @param string[]             $enabled
     * @param array<string,string> $accounts
     *
     * @return string|null
     */
    public static function validateSettings($clientId, $clientSecret, $mode, $enabled, $accounts)
    {
        $clientId = trim((string) $clientId);
        $clientSecret = trim((string) $clientSecret);

        if ($clientId === '') {
            return 'Missing Integration ID.';
        }
        if ($clientSecret === '') {
            return 'Missing Integration Secret.';
        }

        if (!in_array($mode, [self::MODE_UK, self::MODE_EUR, self::MODE_AUTO], true)) {
            $mode = self::MODE_UK;
        }

        if (!is_array($enabled)) {
            $enabled = [];
        }
        if (!is_array($accounts)) {
            $accounts = [];
        }

        $enabled = array_values(array_intersect(
            self::SUPPORTED_CURRENCIES,
            array_map('strtoupper', array_map('strval', $enabled))
        ));
        if ($enabled === []) {
            $enabled = array_keys($accounts);
        }

        if ($mode === self::MODE_UK) {
            $required = array_values(array_intersect(['GBP'], $enabled));
            if ($required === []) {
                return 'UK only mode requires GBP to be enabled.';
            }
        } elseif ($mode === self::MODE_EUR) {
            $required = array_values(array_intersect(self::EU_CURRENCIES, $enabled));
            if ($required === []) {
                return 'European mode requires at least one European currency to be enabled.';
            }
        } else {
            $required = $enabled;
            if ($required === []) {
                return 'Auto currency mode requires at least one currency to be enabled.';
            }
        }

        foreach ($required as $currency) {
            if (empty($accounts[$currency])) {
                return $currency . ' is enabled but has no receiver bank account.';
            }
        }

        return null;
    }
}
