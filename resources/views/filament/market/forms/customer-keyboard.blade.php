<div
    wire:ignore
    x-data
    x-init="
        const keyboardEntry = {
            rootId: 'customer-form-keyboard',
            fieldIds: ['name', 'customer_type_id', 'address', 'mdar', 'libyana', 'card_no'],
            allowInDialog: true,
        };

        const focusName = () => {
            const root = document.getElementById(keyboardEntry.rootId);
            const input = document.getElementById('name');

            if (! root || ! input || ! root.contains(input) || input.disabled) {
                return;
            }

            input.focus();
            input.select?.();
        };

        setTimeout(focusName, 80);
        setTimeout(focusName, 250);

        if (window.__customerKeyboardHandler) {
            document.removeEventListener('keydown', window.__customerKeyboardHandler, true);
        }

        const isVisibleControl = (el) => {
            if (! el || el.disabled || el.type === 'hidden') {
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

            if (el.matches('input, textarea') && typeof el.select === 'function' && ! el.readOnly) {
                el.select();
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

        window.__customerKeyboardHandler = (event) => {
            const root = document.getElementById(keyboardEntry.rootId);

            if (! root || ! root.contains(event.target)) {
                return;
            }

            if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) {
                return;
            }

            const targetDialog = event.target.closest('[role=dialog]');

            if (targetDialog && targetDialog !== root.closest('[role=dialog]')) {
                return;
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

            if (direction > 0 && selectIsOpen(target)) {
                if (! next) {
                    return;
                }

                setTimeout(() => focusControl(resolveControl(next.id)), 50);

                return;
            }

            const selectControl = current.matches('.fi-select-input-btn') ? current : null;

            if (direction > 0 && selectControl && ! selectIsOpen(target) && ! selectHasValue(selectControl)) {
                return;
            }

            if (! next) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            focusControl(resolveControl(next.id));
        };

        document.addEventListener('keydown', window.__customerKeyboardHandler, true);
    "
></div>
