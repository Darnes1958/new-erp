{{--
    تنقل الإدخال بلوحة المفاتيح.
    مرّر keyboardEntry: rootId, fieldIds, commitWhenFilled, commitAlways, stayOnOpenSelect.
    Enter ينتقل للحقل التالي، Shift+Enter يرجع، والأسهم تختار من القوائم.
    الحقول في commitAlways تُبقي سلوك Enter الخاص بها دائماً.
    الحقول في commitWhenFilled تُبقيه عندما تكون معبأة، وتنتقل للتالي إذا كانت فارغة.
--}}
const keyboardEntry = @json($keyboardEntry);

$wire.on('focus-field', ({ field }) => {
    setTimeout(() => {
        const element = document.getElementById(field);

        if (! element) {
            return;
        }

        const input = element.matches('input, textarea, select, button')
            ? element
            : element.querySelector('input:not([type="hidden"]), textarea, select, button');

        if (! input) {
            return;
        }

        input.focus();

        if (typeof input.select === 'function' && ! input.readOnly && input.type !== 'date') {
            input.select();
        }
    }, 150);
});

$wire.on('focus-next', ({ field }) => {
    setTimeout(() => {
        const fields = visibleFields();
        const index = fields.findIndex((el) => el.id === field);

        if (index < 0) {
            return;
        }

        const next = fields[index + 1];

        if (next) {
            scheduleFocus(next.id);
        }
    }, 150);
});

const isVisibleControl = (el) => {
    if (! el || el.disabled || el.type === 'hidden') {
        return false;
    }

    if (el.closest('[inert]')) {
        return false;
    }

    const isDateTrigger = el.type === 'date'
        || el.classList.contains('fi-fo-date-time-picker-display-text-input');

    if (el.readOnly && ! isDateTrigger) {
        return false;
    }

    return el.getClientRects().length > 0;
};

const resolveControl = (id) => {
    const el = document.getElementById(id);

    return isVisibleControl(el) ? el : null;
};

const visibleFields = () => keyboardEntry.fieldIds.map(resolveControl).filter(Boolean);

const selectButton = (target) => {
    if (target?.matches?.('.fi-select-input-btn')) {
        return target;
    }

    return target?.closest?.('.fi-select-input-ctn')?.querySelector('.fi-select-input-btn') ?? null;
};

const selectIsOpen = (target) => {
    const button = selectButton(target);

    if (button?.getAttribute('aria-expanded') === 'true') {
        return true;
    }

    return Boolean(target?.closest?.('.fi-dropdown-panel'));
};

const selectHasValue = (target) => {
    if (target?.matches?.('select')) {
        return target.value !== '';
    }

    const button = selectButton(target) ?? target;

    if (! button?.matches?.('.fi-select-input-btn')) {
        return true;
    }

    return ! button.querySelector('.fi-select-input-placeholder');
};

const focusControl = (el) => {
    if (! el) {
        return;
    }

    el.focus();

    if (
        el.matches('input, textarea')
        && typeof el.select === 'function'
        && ! el.readOnly
        && el.type !== 'date'
        && el.type !== 'checkbox'
    ) {
        el.select();
    }

    if (el.matches('select') && el.value === '' && typeof el.showPicker === 'function') {
        try {
            el.showPicker();
        } catch (error) {
        }
    }

    if (el.matches('.fi-select-input-btn') && el.querySelector('.fi-select-input-placeholder')) {
        el.click();
    }
};

const owningField = (target, fields) => {
    if (fields.includes(target)) {
        return target;
    }

    const button = selectButton(target);

    if (button && fields.includes(button)) {
        return button;
    }

    return null;
};

let pendingFocusId = null;

const controlHasFocus = (el) => {
    const container = el.closest('.fi-fo-field, .fi-select-input-ctn') ?? el;

    return container.contains(document.activeElement);
};

const scheduleFocus = (id) => {
    pendingFocusId = id;

    const attempt = (openIfEmpty) => {
        if (pendingFocusId !== id) {
            return;
        }

        const el = resolveControl(id);

        if (! el) {
            return;
        }

        if (controlHasFocus(el)) {
            pendingFocusId = null;

            return;
        }

        if (openIfEmpty) {
            focusControl(el);
        } else {
            el.focus();
        }
    };

    setTimeout(() => attempt(true), 50);

    const afterCommit = () => {
        setTimeout(() => attempt(false), 40);
    };

    document.addEventListener('livewire:commit', afterCommit, { once: true });
    setTimeout(() => document.removeEventListener('livewire:commit', afterCommit), 1500);
};

const onKey = (event) => {
    const root = document.getElementById(keyboardEntry.rootId);

    if (! root || ! root.contains(event.target)) {
        return;
    }

    if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) {
        return;
    }

    if (event.target.closest('[role="dialog"]')) {
        return;
    }

    if (event.key === 'ArrowDown' && event.target.type === 'date' && typeof event.target.showPicker === 'function') {
        try {
            event.target.showPicker();
            event.preventDefault();

            return;
        } catch (error) {
        }
    }

    if (event.key !== 'Enter') {
        return;
    }

    const target = event.target;
    const button = target.closest('button');
    const isChainButton = target.matches('.fi-select-input-btn')
        || keyboardEntry.fieldIds.includes(target.id)
        || (button && keyboardEntry.fieldIds.includes(button.id));

    if (button && ! isChainButton) {
        return;
    }

    const fields = visibleFields();
    const current = owningField(button && keyboardEntry.fieldIds.includes(button.id) ? button : target, fields);

    if (! current) {
        return;
    }

    const direction = event.shiftKey ? -1 : 1;
    const index = fields.indexOf(current);
    const next = fields[index + direction] ?? null;
    const commitAlways = keyboardEntry.commitAlways ?? [];
    const commitWhenFilled = keyboardEntry.commitWhenFilled ?? [];
    const stayOnOpenSelect = keyboardEntry.stayOnOpenSelect ?? [];

    if (direction > 0 && commitAlways.includes(current.id)) {
        return;
    }

    if (direction > 0 && commitWhenFilled.includes(current.id)) {
        const empty = String(target.value ?? '').trim() === '';

        if (! empty) {
            return;
        }
    }

    if (direction > 0 && selectIsOpen(target)) {
        if (stayOnOpenSelect.includes(current.id) || ! next) {
            return;
        }

        scheduleFocus(next.id);

        return;
    }

    const selectControl = current.matches('select, .fi-select-input-btn') ? current : null;

    if (direction > 0 && selectControl && ! selectIsOpen(target) && ! selectHasValue(selectControl)) {
        if (selectControl.matches('select')) {
            event.preventDefault();
            event.stopPropagation();

            if (typeof selectControl.showPicker === 'function') {
                try {
                    selectControl.showPicker();
                } catch (error) {
                }
            }
        }

        return;
    }

    if (! next) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    const nextControl = resolveControl(next.id);

    if (nextControl) {
        focusControl(nextControl);
    } else {
        scheduleFocus(next.id);
    }
};

if (window.__erpKeyboardHandler) {
    document.removeEventListener('keydown', window.__erpKeyboardHandler, true);
}

window.__erpKeyboardHandler = onKey;
document.addEventListener('keydown', onKey, true);
