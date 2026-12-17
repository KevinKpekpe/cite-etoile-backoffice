import './web-push.js';
import 'bootstrap';
import './customer-autocompletion.js';
import './dashboard-chart.js';


const root = document.documentElement;
const uiCopy = JSON.parse(document.body?.dataset.uiCopy ?? '{}');
const sidebarOpenButton = document.querySelector('[data-sidebar-open]');
const sidebarCloseButtons = document.querySelectorAll('[data-sidebar-close]');
const sidebarCollapseButton = document.querySelector('[data-sidebar-collapse]');
const themeToggle = document.querySelector('[data-theme-toggle]');
const themeLabel = document.querySelector('[data-theme-label]');
const themeIcon = themeToggle?.querySelector('i');

const setSidebarState = (isOpen) => {
    document.body.classList.toggle('is-sidebar-open', isOpen);
    sidebarOpenButton?.setAttribute('aria-expanded', String(isOpen));
};

sidebarOpenButton?.addEventListener('click', () => setSidebarState(true));
sidebarCloseButtons.forEach((button) => button.addEventListener('click', () => setSidebarState(false)));

document.querySelectorAll('.app-sidebar .app-nav-link').forEach((link) => {
    link.addEventListener('click', () => {
        if (window.innerWidth < 1024) {
            setSidebarState(false);
        }
    });
});

const sidebarElement = document.getElementById('app-sidebar');
let touchStartX = 0;

sidebarElement?.addEventListener('touchstart', (event) => {
    touchStartX = event.changedTouches[0].clientX;
}, { passive: true });

sidebarElement?.addEventListener('touchend', (event) => {
    const touchEndX = event.changedTouches[0].clientX;
    if (touchStartX - touchEndX > 50) {
        setSidebarState(false);
    }
}, { passive: true });

const syncSidebarControl = () => {
    const isCollapsed = root.dataset.sidebar === 'collapsed';
    sidebarCollapseButton?.setAttribute('aria-label', isCollapsed ? uiCopy.expandSidebar : uiCopy.collapseSidebar);
    sidebarCollapseButton?.setAttribute('aria-expanded', String(!isCollapsed));
};

sidebarCollapseButton?.addEventListener('click', () => {
    const sidebarState = root.dataset.sidebar === 'collapsed' ? 'expanded' : 'collapsed';
    root.dataset.sidebar = sidebarState;
    localStorage.setItem('cite-etoile-sidebar', sidebarState);
    syncSidebarControl();
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setSidebarState(false);
    }
});

const syncThemeControl = () => {
    const isDark = root.dataset.bsTheme === 'dark';
    themeToggle?.setAttribute('aria-label', isDark ? uiCopy.enableLightMode : uiCopy.enableDarkMode);

    if (themeLabel) {
        themeLabel.textContent = isDark ? uiCopy.lightMode : uiCopy.darkMode;
    }

    if (themeIcon) {
        themeIcon.className = isDark ? 'bi bi-sun' : 'bi bi-moon-stars';
    }
};

themeToggle?.addEventListener('click', () => {
    const theme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    root.dataset.bsTheme = theme;
    root.dataset.theme = theme;
    localStorage.setItem('cite-etoile-theme', theme);
    syncThemeControl();
});

syncThemeControl();
syncSidebarControl();

document.querySelectorAll('[data-auto-submit]').forEach((control) => {
    control.addEventListener('change', () => control.form?.requestSubmit());
});

document.querySelectorAll('[data-plan-select]').forEach((select) => {
    const summary = document.querySelector('[data-plan-summary]');
    const summaryText = summary?.querySelector('[data-plan-summary-text]');
    const developmentMode = document.querySelector('[name=development_payment_mode]');
    const monthlyDevelopmentOption = developmentMode?.querySelector('option[value=monthly]');
    const totalDevelopmentOption = developmentMode?.querySelector('option[value=total]');
    const missingDevelopmentNotice = developmentMode?.closest('label')?.querySelector('[data-development-missing]');

    const updatePlanSummary = () => {
        const option = select.options[select.selectedIndex];
        if (!option) return;
        const duration = Number.parseInt(option.dataset.duration || '0', 10);
        const price = option.dataset.price;
        const monthly = option.dataset.monthly;
        const developmentTotal = option.dataset.developmentTotal;
        const developmentMonthly = option.dataset.developmentMonthly;

        if (monthlyDevelopmentOption) {
            const label = monthlyDevelopmentOption.dataset.label;
            monthlyDevelopmentOption.textContent = developmentMonthly ? `${label} — ${developmentMonthly} USD` : label;
        }
        if (totalDevelopmentOption) {
            const label = totalDevelopmentOption.dataset.label;
            totalDevelopmentOption.textContent = developmentTotal ? `${label} — ${developmentTotal} USD` : label;
        }
        if (missingDevelopmentNotice) {
            missingDevelopmentNotice.hidden = !option.value || Boolean(developmentTotal && developmentMonthly);
        }

        if (!summary || !summaryText || !price) {
            summary?.classList.add('hidden');
            return;
        }

        summary.classList.remove('hidden');
        summaryText.textContent = duration > 0
            ? `Crédit sur ${duration} mois · Total ${price} USD · ${monthly} USD par mois`
            : `Paiement comptant · ${price} USD en une seule fois`;
    };

    select.addEventListener('change', updatePlanSummary);
    updatePlanSummary();
});

document.querySelectorAll('[data-reservation-edit]').forEach((form) => {
    const plan = form.querySelector('[name=payment_plan_id]');
    const newPrice = form.querySelector('[name=new_price]');
    const total = form.querySelector('[data-reservation-total]');
    const monthly = form.querySelector('[data-reservation-monthly]');
    const final = form.querySelector('[data-reservation-final]');
    const format = new Intl.NumberFormat(document.documentElement.lang || 'fr', { style: 'currency', currency: 'USD' });

    const update = () => {
        const option = plan.selectedOptions[0];
        const duration = Number(option.dataset.duration);
        const isAdjusted = Boolean(newPrice?.value);
        const cents = Math.round(Number(isAdjusted ? newPrice.value : option.dataset.price) * 100);
        const monthlyCents = duration > 0
            ? (isAdjusted ? Math.floor(cents / duration) : Math.round(Number(option.dataset.monthly) * 100))
            : 0;
        const lastCents = cents - monthlyCents * (duration - 1);

        total.textContent = format.format(cents / 100);
        monthly.textContent = duration > 0 ? format.format(monthlyCents / 100) : '—';
        final.textContent = duration > 0 ? format.format(lastCents / 100) : '—';
    };

    plan.addEventListener('change', update);
    newPrice?.addEventListener('input', update);
    update();
});

document.querySelectorAll('[data-suggested-amount]').forEach((button) => {
    button.addEventListener('click', () => {
        const amountInput = document.querySelector('#amount-input');

        if (amountInput) {
            amountInput.value = button.dataset.suggestedAmount;
            amountInput.focus();
        }
    });
});

const confirmationModal = document.querySelector('[data-confirm-modal]');
const confirmationMessage = confirmationModal?.querySelector('[data-confirm-message]');
const confirmationTitle = confirmationModal?.querySelector('[data-confirm-title]');
const confirmationAcceptButton = confirmationModal?.querySelector('[data-confirm-accept]');
const confirmationCancelButtons = confirmationModal?.querySelectorAll('[data-confirm-cancel]') ?? [];
let pendingConfirmationForm = null;
let confirmationTrigger = null;

const closeConfirmationModal = () => {
    confirmationModal?.close();
    pendingConfirmationForm = null;
    confirmationTrigger?.focus();
    confirmationTrigger = null;
};

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        pendingConfirmationForm = form;
        confirmationTrigger = event.submitter;

        const message = form.dataset.confirm ?? uiCopy.confirmQuestion;
        const isDestructive = /supprim|corbeille|irréversible/i.test(message);

        if (confirmationMessage) {
            confirmationMessage.textContent = message;
        }

        if (confirmationTitle) {
            confirmationTitle.textContent = isDestructive ? uiCopy.confirmDelete : uiCopy.confirmAction;
        }

        confirmationModal?.showModal();
    });
});

confirmationAcceptButton?.addEventListener('click', () => {
    const form = pendingConfirmationForm;
    pendingConfirmationForm = null;
    confirmationModal?.close();
    form?.submit();
});

confirmationCancelButtons.forEach((button) => button.addEventListener('click', closeConfirmationModal));
confirmationModal?.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeConfirmationModal();
});
confirmationModal?.addEventListener('click', (event) => {
    if (event.target === confirmationModal) {
        closeConfirmationModal();
    }
});

document.querySelectorAll('[data-credentials-panel]').forEach((panel) => {
    const content = panel.querySelector('[data-credentials-content]');
    const copyButton = panel.querySelector('[data-copy-credentials]');
    const downloadButton = panel.querySelector('[data-download-credentials]');
    const markdown = content?.textContent.trim() ?? '';

    copyButton?.addEventListener('click', async () => {
        await navigator.clipboard.writeText(markdown);

        const label = copyButton.querySelector('span');
        const originalLabel = label?.textContent;

        if (label) {
            label.textContent = uiCopy.copied;
            window.setTimeout(() => {
                label.textContent = originalLabel;
            }, 2000);
        }
    });

    downloadButton?.addEventListener('click', () => {
        const url = URL.createObjectURL(new Blob([markdown], { type: 'text/markdown;charset=utf-8' }));
        const link = document.createElement('a');

        link.href = url;
        link.download = downloadButton.dataset.filename;
        link.click();
        URL.revokeObjectURL(url);
    });
});

document.querySelectorAll('[data-app-toast]').forEach((toast) => {
    const dismiss = () => {
        toast.classList.add('is-leaving');
        window.setTimeout(() => toast.remove(), 180);
    };

    toast.querySelector('[data-toast-close]')?.addEventListener('click', dismiss);
    window.setTimeout(dismiss, 5000);
});
document.querySelectorAll('[data-password-visibility-toggle]').forEach((toggle) => {
    const input = document.getElementById(toggle.getAttribute('aria-controls'));
    const icon = toggle.querySelector('[data-password-visibility-icon]');

    if (!input || !icon) {
        return;
    }

    toggle.addEventListener('click', () => {
        const shouldShowPassword = input.type === 'password';

        input.type = shouldShowPassword ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(shouldShowPassword));
        toggle.setAttribute('aria-label', shouldShowPassword ? toggle.dataset.hideLabel : toggle.dataset.showLabel);
        icon.classList.toggle('bi-eye', !shouldShowPassword);
        icon.classList.toggle('bi-eye-slash', shouldShowPassword);
    });
});
