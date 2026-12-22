function formatUsd(value) {
    const n = Number.isFinite(value) ? value : 0;
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function initWithdrawForm(form) {
    if (!form || form.dataset.withdrawInit === '1') {
        return;
    }
    form.dataset.withdrawInit = '1';

    const balance = parseFloat(form.dataset.balance || '0') || 0;
    const parseFeeRate = (value, fallback = 0) => {
        const n = parseFloat(value);
        return Number.isFinite(n) ? n : fallback;
    };
    let feeRate = parseFeeRate(form.dataset.feeRate, 0);
    const minAmount = parseFloat(form.dataset.min || '1') || 1;
    const requireDest = form.dataset.requireDest !== '0';
    const requirePhoneFor = (form.dataset.requirePhoneFor || '').trim();
    const phoneProviders = (form.dataset.requirePhoneProviders || '')
        .split(',')
        .map(function (v) { return v.trim(); })
        .filter(Boolean);
    const maxAmount = form.dataset.max
        ? parseFloat(form.dataset.max) || 0
        : balance;
    const isDeposit = form.classList.contains('member-deposit-form');
    const defaultSubmitLabel = isDeposit ? 'Confirmer le dépôt' : 'Confirmer le retrait';

    const methodSelect = form.querySelector('[data-withdraw-method-select]');
    const methodButtons = form.querySelectorAll('[data-withdraw-method]');
    const amountInput = form.querySelector('[data-withdraw-amount]');
    const maxBtn = form.querySelector('[data-withdraw-max]');
    const submitBtn = form.querySelector('[data-withdraw-submit]');

    const grossEl = form.querySelector('[data-withdraw-summary-gross]');
    const feeEl = form.querySelector('[data-withdraw-summary-fee]');
    const feeLabelEl = form.querySelector('[data-withdraw-fee-label]');
    const netEl = form.querySelector('[data-withdraw-summary-net]');

    const fieldGroups = form.querySelectorAll('[data-withdraw-fields]');

    function activeMethod() {
        return methodSelect ? methodSelect.value : 'guichet';
    }

    function activeProviderSelect() {
        const group = form.querySelector('[data-withdraw-fields="mobile_money"]');
        if (!group) {
            return null;
        }
        return group.querySelector('[data-optgateway-provider], select[name="provider"]');
    }

    function activeProvider() {
        const select = activeProviderSelect();
        return select ? String(select.value || '') : '';
    }

    function providerRequiresPhone(provider) {
        const select = activeProviderSelect();
        if (select) {
            const option = select.selectedOptions && select.selectedOptions[0]
                ? select.selectedOptions[0]
                : null;
            if (option && option.dataset.requiresPhone !== undefined) {
                return option.dataset.requiresPhone === '1';
            }
        }
        if (phoneProviders.length === 0) {
            return true;
        }
        return phoneProviders.indexOf(provider) !== -1;
    }

    function syncFeeRateFromMethod(button) {
        if (button && button.dataset.feeRate !== undefined) {
            feeRate = parseFeeRate(button.dataset.feeRate, 0);
        } else {
            feeRate = parseFeeRate(form.dataset.feeRate, 0);
        }
        if (feeLabelEl) {
            feeLabelEl.textContent = feeRate > 0 ? ('Frais (' + (feeRate * 100).toLocaleString('fr-FR') + ' %)') : 'Frais';
        }
    }

    function phoneRequiredForActiveMethod() {
        if (requirePhoneFor === '' || activeMethod() !== requirePhoneFor) {
            return false;
        }
        if (! activeProvider()) {
            return false;
        }
        return providerRequiresPhone(activeProvider());
    }

    function providerRequiredForActiveMethod() {
        return activeMethod() === 'mobile_money';
    }

    function providerOkForActiveMethod() {
        if (! providerRequiredForActiveMethod()) {
            return true;
        }
        return activeProvider() !== '';
    }

    function syncInfoHint() {
        const hint = form.querySelector('[data-withdraw-info-hint]');
        if (!hint) {
            return;
        }
        if (providerRequiredForActiveMethod()) {
            hint.textContent = 'obligatoire';
        } else {
            hint.textContent = 'optionnel';
        }
    }

    function syncProviderChoiceHint() {
        const picker = form.querySelector('[data-optgateway-channel-picker]');
        if (!picker) {
            return;
        }
        const hint = picker.querySelector('[data-optgateway-choice-hint]');
        if (!hint) {
            return;
        }
        const show = providerRequiredForActiveMethod() && !providerOkForActiveMethod();
        hint.hidden = !show;
    }

    function visiblePhoneInput() {
        const group = form.querySelector('[data-withdraw-fields="mobile_money"]');
        if (!group || group.hidden) {
            return null;
        }
        return group.querySelector('[data-deposit-phone], input[name="phone_number"], input[name="phone"]');
    }

    function visibleDestInput() {
        const method = activeMethod();
        const group = form.querySelector('[data-withdraw-fields="' + method + '"]');
        if (!group) {
            return null;
        }
        return group.querySelector('input:not([data-deposit-phone]), textarea');
    }

    function syncOptGatewayPhoneUi() {
        const group = form.querySelector('[data-withdraw-fields="mobile_money"]');
        if (!group) {
            return;
        }
        const needsPhone = phoneRequiredForActiveMethod();
        const phoneWrap = group.querySelector('[data-optgateway-phone-wrap]');
        const cardHint = group.querySelector('[data-optgateway-card-hint]');
        if (phoneWrap) {
            phoneWrap.hidden = !needsPhone;
            phoneWrap.classList.toggle('hidden', !needsPhone);
        }
        if (cardHint) {
            cardHint.hidden = needsPhone;
            cardHint.classList.toggle('hidden', needsPhone);
        }

        const select = activeProviderSelect();
        if (select && amountInput) {
            const option = select.selectedOptions && select.selectedOptions[0]
                ? select.selectedOptions[0]
                : null;
            const minUsd = option && option.dataset.minUsd
                ? parseFloat(option.dataset.minUsd)
                : minAmount;
            if (Number.isFinite(minUsd) && minUsd > 0) {
                amountInput.min = String(minUsd);
            }
        }
    }

    function syncFieldRequirements() {
        fieldGroups.forEach(function (group) {
            const method = group.getAttribute('data-withdraw-fields');
            const isActive = method === activeMethod();
            group.hidden = !isActive;
            group.classList.toggle('hidden', !isActive);

            group.querySelectorAll('input, textarea, select').forEach(function (el) {
                const isPhone = el.matches('[data-deposit-phone], input[name="phone_number"]');
                if (isPhone) {
                    el.required = isActive && phoneRequiredForActiveMethod();
                } else if (el.tagName === 'SELECT' && el.name === 'provider') {
                    el.required = isActive;
                } else {
                    el.required = isActive && requireDest && !isPhone;
                }
                if (!isActive) {
                    el.removeAttribute('aria-invalid');
                }
            });
        });
        syncOptGatewayPhoneUi();
    }

    function setCollapsibleOpen(section, open) {
        if (!section) {
            return;
        }
        const toggle = section.querySelector('[data-withdraw-collapsible-toggle]');
        const body = section.querySelector('[data-withdraw-collapsible-body]');
        section.classList.toggle('is-open', open);
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (body) {
            body.hidden = !open;
        }
    }

    function syncCollapsibleForMethod(method) {
        form.querySelectorAll('[data-withdraw-collapsible]').forEach(function (section) {
            const auto = (section.dataset.withdrawCollapsibleAuto || '')
                .split(',')
                .map(function (v) { return v.trim(); })
                .filter(Boolean);
            if (auto.indexOf(method) !== -1) {
                setCollapsibleOpen(section, true);
            }
        });
    }

    function selectMethod(method, button) {
        if (button && (button.disabled || button.getAttribute('aria-disabled') === 'true')) {
            return;
        }
        if (methodSelect) {
            methodSelect.value = method;
        }
        methodButtons.forEach(function (btn) {
            btn.classList.toggle('is-selected', btn === button);
        });
        syncFeeRateFromMethod(button);
        syncFieldRequirements();
        syncCollapsibleForMethod(method);
        syncInfoHint();
        syncProviderChoiceHint();
        updateSummary();
    }

    function selectOptGatewayChannel(channel, button) {
        const select = activeProviderSelect();
        if (!select || !channel) {
            return;
        }
        select.value = channel;

        const picker = form.querySelector('[data-optgateway-channel-picker]');
        if (picker) {
            picker.querySelectorAll('[data-optgateway-channel]').forEach(function (btn) {
                const on = btn === button || btn.dataset.optgatewayChannel === channel;
                btn.classList.toggle('is-selected', on);
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        }

        select.dispatchEvent(new Event('change', { bubbles: true }));
        syncOptGatewayPhoneUi();
        syncProviderChoiceHint();
        updateSummary();
    }

    function parseAmount() {
        if (!amountInput) {
            return 0;
        }
        const raw = parseFloat(amountInput.value);
        return Number.isFinite(raw) ? raw : 0;
    }

    function updateSummary() {
        const amount = parseAmount();
        const fee = amount > 0 ? amount * feeRate : 0;
        const net = Math.max(0, amount - fee);

        if (grossEl) {
            grossEl.textContent = formatUsd(amount);
        }
        if (feeEl) {
            feeEl.textContent = formatUsd(fee);
        }
        if (netEl) {
            netEl.textContent = formatUsd(net);
        }

        const method = activeMethod();
        const dest = visibleDestInput();
        const needsDest = requireDest && method !== 'guichet';
        const destOk = !needsDest || (dest ? String(dest.value || '').trim().length > 0 : false);

        let phoneOk = true;
        if (phoneRequiredForActiveMethod()) {
            const phone = visiblePhoneInput();
            phoneOk = !!(phone && String(phone.value || '').trim().length >= 9);
        }

        const providerOk = providerOkForActiveMethod();

        let effectiveMin = minAmount;
        const providerSelect = activeProviderSelect();
        if (activeMethod() === 'mobile_money' && providerSelect && providerSelect.value && providerSelect.selectedOptions[0]) {
            const minUsd = parseFloat(providerSelect.selectedOptions[0].dataset.minUsd || '');
            if (Number.isFinite(minUsd) && minUsd > 0) {
                effectiveMin = minUsd;
            }
        }

        let amountOk = amount >= effectiveMin && amount <= maxAmount;
        if (!isDeposit && balance <= 0) {
            amountOk = false;
        }

        const canSubmit = amountOk && destOk && phoneOk && providerOk;

        if (submitBtn) {
            submitBtn.disabled = !canSubmit;
            if (canSubmit) {
                submitBtn.textContent = 'Confirmer ' + formatUsd(amount);
            } else {
                submitBtn.textContent = defaultSubmitLabel;
            }
        }
    }

    methodButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectMethod(btn.dataset.method, btn);
        });
    });

    form.querySelectorAll('[data-optgateway-channel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectOptGatewayChannel(btn.dataset.optgatewayChannel, btn);
        });
    });

    form.querySelectorAll('[data-withdraw-collapsible]').forEach(function (section) {
        const toggle = section.querySelector('[data-withdraw-collapsible-toggle]');
        if (!toggle) {
            return;
        }
        toggle.addEventListener('click', function () {
            setCollapsibleOpen(section, !section.classList.contains('is-open'));
        });
    });

    if (amountInput) {
        amountInput.addEventListener('input', updateSummary);
        amountInput.addEventListener('change', updateSummary);
    }

    if (maxBtn && amountInput) {
        maxBtn.addEventListener('click', function () {
            const maxVal = balance >= minAmount ? balance : 0;
            amountInput.value = maxVal > 0 ? maxVal.toFixed(2) : '';
            updateSummary();
        });
    }

    fieldGroups.forEach(function (group) {
        group.querySelectorAll('input, textarea, select').forEach(function (el) {
            el.addEventListener('input', updateSummary);
            el.addEventListener('change', updateSummary);
        });
    });

    form.addEventListener('submit', function (event) {
        if (!providerOkForActiveMethod()) {
            event.preventDefault();
            syncCollapsibleForMethod('mobile_money');
            syncProviderChoiceHint();
            const firstChannel = form.querySelector('[data-optgateway-channel]');
            if (firstChannel) {
                firstChannel.focus();
            }
            return false;
        }
        if (phoneRequiredForActiveMethod()) {
            const phone = visiblePhoneInput();
            if (!phone || String(phone.value || '').trim().length < 9) {
                event.preventDefault();
                if (phone) {
                    phone.setAttribute('aria-invalid', 'true');
                    phone.focus();
                }
                return false;
            }
        }
        return true;
    });

    const preselected = form.querySelector('.member-withdraw-method.is-selected');
    if (preselected) {
        selectMethod(preselected.dataset.method, preselected);
    } else {
        syncFieldRequirements();
        updateSummary();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-withdraw-form]').forEach(initWithdrawForm);
});

export { initWithdrawForm };
