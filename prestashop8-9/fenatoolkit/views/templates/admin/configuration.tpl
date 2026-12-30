{*
* Fena PrestaShop admin — EU + UK currency / bank configuration
* Copyright since 2023 Fena Labs Ltd
*}
<link rel="stylesheet" href="{$module_dir|escape:'html':'UTF-8'}views/css/fena_admin.css" />

{if isset($confirmation) && $confirmation}
    <div class="alert alert-success">{$confirmation|escape:'html':'UTF-8'}</div>
{/if}
{if isset($error_message) && $error_message}
    <div class="alert alert-danger">{$error_message|escape:'html':'UTF-8'}</div>
{/if}

<form method="post" id="form-fena-config">
    <div class="fena-admin" id="fena-admin-settings">
        <div class="fena-admin-hero">
            <div class="fena-admin-hero__brand">
                <div class="fena-admin-hero__mark">
                    <img src="{$logo_url|escape:'html':'UTF-8'}" alt="Fena" />
                </div>
                <div>
                    <h2 class="fena-admin-hero__title">{l s='Fena Payments' mod='fenatoolkit'}</h2>
                    <p class="fena-admin-hero__sub">{l s='Connect your Fena terminal and assign a receiver bank to every currency you want to accept.' mod='fenatoolkit'}</p>
                </div>
            </div>
            <div class="fena-admin-hero__actions">
                <a class="fena-btn fena-btn--ghost" href="{$support_mail|escape:'html':'UTF-8'}">{l s='Need help? Create a support ticket' mod='fenatoolkit'}</a>
            </div>
        </div>

        <div class="fena-card">
            <div class="fena-card__header">
                <div>
                    <h3 class="fena-card__title">{l s='Store endpoints' mod='fenatoolkit'}</h3>
                    <p class="fena-card__desc">{l s='Add these URLs in your Fena dashboard. Copy them exactly as shown.' mod='fenatoolkit'}</p>
                </div>
            </div>
            <div class="fena-card__body">
                <div class="fena-url-grid">
                    <div class="fena-url-item">
                        <div class="fena-url-item__label">
                            <span>{l s='Webhook URL' mod='fenatoolkit'}</span>
                            <button type="button" class="fena-btn fena-btn--outline fena-btn--sm fena-copy-btn" data-copy="{$webhook_url|escape:'html':'UTF-8'}">{l s='Copy' mod='fenatoolkit'}</button>
                        </div>
                        <pre class="fena-url-item__value">{$webhook_url|escape:'html':'UTF-8'}</pre>
                    </div>
                    <div class="fena-url-item">
                        <div class="fena-url-item__label">
                            <span>{l s='Redirect URL' mod='fenatoolkit'}</span>
                            <button type="button" class="fena-btn fena-btn--outline fena-btn--sm fena-copy-btn" data-copy="{$redirect_url|escape:'html':'UTF-8'}">{l s='Copy' mod='fenatoolkit'}</button>
                        </div>
                        <pre class="fena-url-item__value">{$redirect_url|escape:'html':'UTF-8'}</pre>
                    </div>
                </div>
            </div>
        </div>

        <div class="fena-card">
            <div class="fena-card__header">
                <div>
                    <h3 class="fena-card__title">{l s='Terminal credentials' mod='fenatoolkit'}</h3>
                    <p class="fena-card__desc">{l s='Validate your Integration ID and Secret to load verified receiver bank accounts (including Sandbox).' mod='fenatoolkit'}</p>
                </div>
            </div>
            <div class="fena-card__body">
                <div class="fena-field-grid">
                    <div class="fena-field">
                        <label for="clientId">{l s='Integration ID' mod='fenatoolkit'}</label>
                        <input type="text" name="clientId" id="clientId" value="{$FENA_CLIENTID|escape:'html':'UTF-8'}" autocomplete="off" />
                    </div>
                    <div class="fena-field">
                        <label for="clientSecret">{l s='Integration Secret' mod='fenatoolkit'}</label>
                        <input type="password" name="clientSecret" id="clientSecret" value="{$FENA_CLIENTSECRET|escape:'html':'UTF-8'}" autocomplete="off" />
                    </div>
                    <div class="fena-field fena-field--full">
                        <div class="fena-validate-row">
                            <button type="button" class="fena-btn fena-btn--primary" id="fena-validate-terminals">
                                <span class="fena-btn__spinner" aria-hidden="true"></span>
                                <span class="fena-btn__label">{l s='Validate terminals & fetch banks' mod='fenatoolkit'}</span>
                            </button>
                            <div class="fena-status" id="fena-validate-status" role="status" aria-live="polite"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="fena-card">
            <div class="fena-card__header">
                <div>
                    <h3 class="fena-card__title">{l s='Currency & receiver banks' mod='fenatoolkit'}</h3>
                    <p class="fena-card__desc">{l s='Enable each currency you accept and assign its matching receiver bank. Checkout uses the order currency to select the exact bank.' mod='fenatoolkit'}</p>
                </div>
            </div>
            <div class="fena-card__body">
                <div class="fena-modes" role="radiogroup">
                    <label class="fena-mode">
                        <input type="radio" name="currency_mode" id="fena_mode_uk" value="uk"{if $FENA_CURRENCY_MODE == 'uk' || !$FENA_CURRENCY_MODE} checked{/if} />
                        <span class="fena-mode__body">
                            <strong>{l s='UK only (GBP)' mod='fenatoolkit'}</strong>
                            <span>{l s='Accept enabled GBP payments only.' mod='fenatoolkit'}</span>
                        </span>
                    </label>
                    <label class="fena-mode">
                        <input type="radio" name="currency_mode" id="fena_mode_eur" value="eur"{if $FENA_CURRENCY_MODE == 'eur'} checked{/if} />
                        <span class="fena-mode__body">
                            <strong>{l s='European currencies' mod='fenatoolkit'}</strong>
                            <span>{l s='Accept the enabled European currencies below.' mod='fenatoolkit'}</span>
                        </span>
                    </label>
                    <label class="fena-mode">
                        <input type="radio" name="currency_mode" id="fena_mode_auto" value="auto"{if $FENA_CURRENCY_MODE == 'auto'} checked{/if} />
                        <span class="fena-mode__body">
                            <strong>{l s='Auto (order currency)' mod='fenatoolkit'}</strong>
                            <span>{l s='Match every order currency to its own receiver bank.' mod='fenatoolkit'}</span>
                        </span>
                    </label>
                </div>

                <div class="fena-currency-groups">
                    <section class="fena-currency-group" id="fena-group-gbp">
                        <div class="fena-currency-group__header"><strong>{l s='UK bank' mod='fenatoolkit'}</strong></div>
                        <div class="fena-currency-grid fena-currency-grid--gbp">
                            {assign var=card value=$fena_currency_cards.GBP}
                            <article class="fena-currency-card{if $card.enabled} is-enabled{/if}" data-fena-currency="GBP">
                                <label class="fena-currency-card__toggle" for="fena_enable_gbp">
                                    <input type="checkbox" id="fena_enable_gbp" data-fena-currency-enable="GBP" value="1"{if $card.enabled} checked{/if} />
                                    <span class="fena-currency-card__identity"><strong>GBP</strong><span>British Pound</span></span>
                                    <span class="fena-currency-card__region">United Kingdom</span>
                                </label>
                                <div class="fena-currency-card__bank" data-fena-currency-bank{if !$card.enabled} hidden{/if}>
                                    <label for="fena_dropdown_gbp">{l s='GBP receiver bank' mod='fenatoolkit'}</label>
                                    <select id="fena_dropdown_gbp" data-fena-currency-select="GBP">
                                        {if $card.id}
                                            <option value="{$card.id|escape:'html':'UTF-8'}" data-name="{$card.name|escape:'html':'UTF-8'}" selected>{if $card.name}{$card.name|escape:'html':'UTF-8'}{else}{$card.id|escape:'html':'UTF-8'}{/if}</option>
                                        {else}
                                            <option value="">{l s='Validate terminals to load GBP banks…' mod='fenatoolkit'}</option>
                                        {/if}
                                    </select>
                                </div>
                            </article>
                        </div>
                    </section>
                    <section class="fena-currency-group" id="fena-group-eu">
                        <div class="fena-currency-group__header"><strong>{l s='European banks' mod='fenatoolkit'}</strong></div>
                        <div class="fena-currency-grid">
                            {foreach from=$fena_eu_currencies item=code}
                                {assign var=card value=$fena_currency_cards[$code]}
                                {assign var=key value=$code|lower}
                                <article class="fena-currency-card{if $card.enabled} is-enabled{/if}" data-fena-currency="{$code|escape:'html':'UTF-8'}">
                                    <label class="fena-currency-card__toggle" for="fena_enable_{$key|escape:'html':'UTF-8'}">
                                        <input type="checkbox" id="fena_enable_{$key|escape:'html':'UTF-8'}" data-fena-currency-enable="{$code|escape:'html':'UTF-8'}" value="1"{if $card.enabled} checked{/if} />
                                        <span class="fena-currency-card__identity"><strong>{$code|escape:'html':'UTF-8'}</strong><span>{$card.meta_name|escape:'html':'UTF-8'}</span></span>
                                        <span class="fena-currency-card__region">{$card.meta_region|escape:'html':'UTF-8'}</span>
                                    </label>
                                    <div class="fena-currency-card__bank" data-fena-currency-bank{if !$card.enabled} hidden{/if}>
                                        <label for="fena_dropdown_{$key|escape:'html':'UTF-8'}">{$code|escape:'html':'UTF-8'} {l s='receiver bank' mod='fenatoolkit'}</label>
                                        <select id="fena_dropdown_{$key|escape:'html':'UTF-8'}" data-fena-currency-select="{$code|escape:'html':'UTF-8'}">
                                            {if $card.id}
                                                <option value="{$card.id|escape:'html':'UTF-8'}" data-name="{$card.name|escape:'html':'UTF-8'}" selected>{if $card.name}{$card.name|escape:'html':'UTF-8'}{else}{$card.id|escape:'html':'UTF-8'}{/if}</option>
                                            {else}
                                                <option value="">{l s='Validate terminals to load banks…' mod='fenatoolkit'}</option>
                                            {/if}
                                        </select>
                                    </div>
                                </article>
                            {/foreach}
                        </div>
                    </section>
                </div>

                <input type="hidden" name="enabled_currencies" id="enabled_currencies" value="{$FENA_ENABLED_CURRENCIES|escape:'html':'UTF-8'}" />
                {foreach from=$fena_currency_cards key=code item=card}
                    {assign var=key value=$code|lower}
                    <input type="hidden" name="bank_{$key|escape:'html':'UTF-8'}" id="bank_{$key|escape:'html':'UTF-8'}" value="{$card.id|escape:'html':'UTF-8'}" />
                    <input type="hidden" name="bank_{$key|escape:'html':'UTF-8'}_name" id="bank_{$key|escape:'html':'UTF-8'}_name" value="{$card.name|escape:'html':'UTF-8'}" />
                {/foreach}
                <input type="hidden" name="bank_accounts" id="bank_accounts" value="{$FENA_BANK_ACCOUNTS|escape:'html':'UTF-8'}" />
                <input type="hidden" name="bank_id" id="bank_id" value="{$FENA_BANK_ID|escape:'html':'UTF-8'}" />
            </div>
        </div>

        <div class="panel-footer" style="background: transparent; border: 0; padding: 0 0 24px;">
            <button type="submit" class="fena-btn fena-btn--primary" name="fenaClient" value="1">
                <i class="process-icon-save"></i>
                {l s='Save' mod='fenatoolkit'}
            </button>
        </div>
    </div>
</form>

<script>
(function () {
    const terminalIdField = document.getElementById('clientId');
    const terminalSecretField = document.getElementById('clientSecret');
    const validateBtn = document.getElementById('fena-validate-terminals');
    const statusEl = document.getElementById('fena-validate-status');
    const currencyCodes = ['GBP','EUR','SEK','CZK','RON','PLN','HUF','DKK'];
    const supportedCurrencies = new Set(currencyCodes);
    const groupGbp = document.getElementById('fena-group-gbp');
    const groupEu = document.getElementById('fena-group-eu');
    const fieldEnabled = document.getElementById('enabled_currencies');
    const fieldMap = document.getElementById('bank_accounts');
    const fieldLegacyId = document.getElementById('bank_id');
    const currencyControls = {};
    currencyCodes.forEach(function (currency) {
        const key = currency.toLowerCase();
        currencyControls[currency] = {
            card: document.querySelector('[data-fena-currency="' + currency + '"]'),
            checkbox: document.querySelector('[data-fena-currency-enable="' + currency + '"]'),
            bank: document.querySelector('[data-fena-currency="' + currency + '"] [data-fena-currency-bank]'),
            select: document.querySelector('[data-fena-currency-select="' + currency + '"]'),
            fieldId: document.getElementById('bank_' + key),
            fieldName: document.getElementById('bank_' + key + '_name')
        };
    });
    const modeInputs = document.querySelectorAll('input[name="currency_mode"]');
    let allBanks = [];

    function setStatus(type, message) {
        if (!statusEl) return;
        statusEl.className = 'fena-status is-visible fena-status--' + type;
        statusEl.textContent = message;
    }
    function clearStatus() {
        if (!statusEl) return;
        statusEl.className = 'fena-status';
        statusEl.textContent = '';
    }
    function normalizeCurrency(account) {
        const raw = account && account.currency != null ? String(account.currency).trim().toUpperCase() : '';
        return raw !== '' ? raw : 'GBP';
    }

    function isSelectableBankAccount(account) {
        const currency = normalizeCurrency(account);
        if (currency === 'GBP') {
            return true;
        }
                const consentId = account && account.consentID != null ? String(account.consentID).trim() : '';
        const manuallyWhitelisted = Boolean(
            account && (account.isManuallyWhitelisted === true || account.isManuallyWhitelisted === 'true')
        );
        const createdManually = Boolean(
            account && String(account.creationType || '').toLowerCase() === 'manual'
        );
        const satisfied = Boolean(account && account.satisfiedFieldsForInternationalPayments === true);
        return (consentId !== '' || manuallyWhitelisted || createdManually) && satisfied;
    }

    function formatBankLabel(account) {
        const name = (account && account.name) ? String(account.name) : 'Unnamed account';
        const currency = normalizeCurrency(account);
        const type = account && account.identificationType ? String(account.identificationType) : '';
        const parts = [name];
        if (type === 'SORT_CODE_ACCOUNT_NUMBER') {
            let sort = account.sortCode ? String(account.sortCode).replace(/\D+/g, '') : '';
            if (sort.length === 6) parts.push(sort.slice(0, 2) + '-' + sort.slice(2, 4) + '-' + sort.slice(4, 6));
            const acct = account.accountNumber ? String(account.accountNumber) : '';
            if (acct) parts.push('····' + acct.slice(-4));
        } else {
            const country = account && account.countryCode ? String(account.countryCode).toUpperCase() : '';
            if (country) parts.push(country);
            parts.push(currency);
        }
        let label = parts.filter(Boolean).join(' · ');
        if (account && (account.isSandbox || name.toLowerCase() === 'sandbox')) label += ' (Sandbox)';
        return label;
    }
    function getMode() {
        const checked = document.querySelector('input[name="currency_mode"]:checked');
        return checked ? checked.value : 'uk';
    }
    function updatePanels() {
        const mode = getMode();
        if (groupGbp) groupGbp.hidden = mode === 'eur';
        if (groupEu) groupEu.hidden = mode === 'uk';
        currencyCodes.forEach(function (currency) {
            const control = currencyControls[currency];
            if (!control || !control.checkbox || !control.bank || !control.card) return;
            const modeAllows = mode === 'auto' || (mode === 'uk' && currency === 'GBP') || (mode === 'eur' && currency !== 'GBP');
            const enabled = modeAllows && control.checkbox.checked;
            control.bank.hidden = !enabled;
            control.card.classList.toggle('is-enabled', enabled);
        });
        syncHiddenFields();
    }
    function fillSelect(selectEl, accounts, selectedId) {
        if (!selectEl) return;
        selectEl.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.text = accounts.length ? 'Select a bank account…' : 'No verified accounts for this currency';
        selectEl.appendChild(placeholder);
        accounts.forEach(function (item) {
            const id = item.id || item._id || '';
            if (!id) return;
            const opt = document.createElement('option');
            opt.value = id;
            opt.text = formatBankLabel(item);
            opt.dataset.name = item.name || '';
            if (selectedId && selectedId === id) opt.selected = true;
            selectEl.appendChild(opt);
        });
    }
    function populateDropdowns() {
        currencyCodes.forEach(function (currency) {
            const control = currencyControls[currency];
            if (!control || !control.select) return;
            const accounts = allBanks.filter(function (account) { return normalizeCurrency(account) === currency; });
            const selected = control.fieldId ? control.fieldId.value : '';
            fillSelect(control.select, accounts, selected);
            if (accounts.length === 1 && !selected) control.select.value = accounts[0].id || accounts[0]._id || '';
        });
        syncHiddenFields();
    }
    function syncHiddenFields() {
        const mode = getMode();
        const map = {};
        const enabled = [];
        const names = {};
        currencyCodes.forEach(function (currency) {
            const control = currencyControls[currency];
            if (!control) return;
            const modeAllows = mode === 'auto' || (mode === 'uk' && currency === 'GBP') || (mode === 'eur' && currency !== 'GBP');
            const isEnabled = Boolean(modeAllows && control.checkbox && control.checkbox.checked);
            const selected = control.select && control.select.options ? control.select.options[control.select.selectedIndex] : null;
            const id = isEnabled && control.select ? (control.select.value || '') : '';
            const name = selected && selected.dataset ? (selected.dataset.name || selected.text || '') : '';
            if (control.fieldId) control.fieldId.value = id;
            if (control.fieldName) control.fieldName.value = id ? name : '';
            if (isEnabled) enabled.push(currency);
            if (id) { map[currency] = id; names[currency] = name; }
        });
        if (fieldEnabled) fieldEnabled.value = JSON.stringify(enabled);
        if (fieldMap) fieldMap.value = JSON.stringify(map);
        const legacyCurrency = mode === 'eur'
            ? enabled.find(function (currency) { return currency !== 'GBP' && map[currency]; })
            : (map.GBP ? 'GBP' : enabled.find(function (currency) { return map[currency]; }));
        if (fieldLegacyId) fieldLegacyId.value = legacyCurrency ? map[legacyCurrency] : '';
    }
    async function fetchAllBankPages(id, secret) {
        const docs = [];
        let page = 1;
        while (true) {
            const url = 'https://epos.api.stage-gcp.fena.co/open/company/bank-accounts/list?page=' + page + '&limit=25';
            const response = await fetch(url, { headers: { 'integration-id': id, 'secret-key': secret } });
            if (!response.ok) throw new Error('Invalid credentials or unable to reach Fena. Check your Integration ID and Secret.');
            const result = await response.json();
            const batch = (result && result.data && Array.isArray(result.data.docs)) ? result.data.docs : [];
            if (batch.length === 0) break;
            docs.push.apply(docs, batch);
            if (batch.length < 25) break;
            page += 1;
            if (page > 50) break;
        }
        return docs;
    }
    async function validateAndFetchBanks() {
        if (!terminalIdField || !terminalSecretField) return;
        const id = (terminalIdField.value || '').trim();
        const secret = (terminalSecretField.value || '').trim();
        if (!id || !secret) { setStatus('err', 'Please enter both Integration ID and Secret.'); return; }
        validateBtn.classList.add('is-loading');
        validateBtn.disabled = true;
        clearStatus();
        try {
            const docs = await fetchAllBankPages(id, secret);
            const verified = docs.filter(function (item) { return item && item.status === 'verified'; });
            allBanks = verified.filter(function (item) {
        return supportedCurrencies.has(normalizeCurrency(item)) && isSelectableBankAccount(item);
       });
            populateDropdowns();
            updatePanels();
            if (allBanks.length === 0) {
                setStatus('err', 'Terminals validated, but no verified accounts for the supported currencies were returned.');
                return;
            }
            const summary = currencyCodes.map(function (currency) {
                const count = allBanks.filter(function (account) { return normalizeCurrency(account) === currency; }).length;
                return count ? (count + ' ' + currency) : '';
            }).filter(Boolean);
            setStatus('ok', 'Terminals validated. Loaded ' + allBanks.length + ' account(s): ' + summary.join(', ') + '.');
        } catch (error) {
            setStatus('err', error.message || 'Failed to validate terminals.');
        } finally {
            validateBtn.classList.remove('is-loading');
            validateBtn.disabled = false;
        }
    }
    if (validateBtn) validateBtn.addEventListener('click', validateAndFetchBanks);
    modeInputs.forEach(function (input) { input.addEventListener('change', updatePanels); });
    currencyCodes.forEach(function (currency) {
        const control = currencyControls[currency];
        if (control && control.checkbox) control.checkbox.addEventListener('change', updatePanels);
        if (control && control.select) control.select.addEventListener('change', syncHiddenFields);
    });
    document.querySelectorAll('.fena-copy-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const value = btn.getAttribute('data-copy') || '';
            const original = btn.textContent;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) await navigator.clipboard.writeText(value);
                else {
                    const ta = document.createElement('textarea');
                    ta.value = value;
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                btn.textContent = 'Copied';
                setTimeout(function () { btn.textContent = original; }, 1400);
            } catch (e) {
                btn.textContent = 'Failed';
                setTimeout(function () { btn.textContent = original; }, 1400);
            }
        });
    });
    updatePanels();
})();
</script>
