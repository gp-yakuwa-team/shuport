import { api } from '../lib/api.js';
import { supabase } from '../lib/supabase.js';
import { setupStickyToolbar } from '../lib/sticky-toolbar.js';

const LINK_KINDS = ['GitHub', 'ポートフォリオ', 'Qiita', 'X', 'その他'];
const LIMITS = {
    school: 50,
    department: 50,
    longText: 1000,
    qualification: 40,
    hobby: 200,
    freeTitle: 50,
    freeContent: 1000,
};
const MAX_EDUCATIONS = 10;
const MIN_MONTH_YEAR = 1900;
const MAX_MONTH_YEAR = 2100;
const TEXTAREA_AUTO_GROW_LIMIT = 500;
const EDUCATION_TYPES = ['入学', '卒業', '卒業見込み', '中退'];
const QUALIFICATION_STATUSES = ['合格', '認定', '取得', 'その他'];

const INPUT_CLS =
    'mt-space-2 block h-control-height-sp w-full min-w-0 rounded-md border border-border bg-bg-surface px-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc';
const MONTH_CONTROL_CLS =
    'flex h-control-height-sp min-w-0 items-center justify-between rounded-md border border-border bg-bg-surface px-space-3 text-body font-normal text-text-primary focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:bg-bg-page md:h-control-height-pc';
const TEXTAREA_CLS =
    'mt-space-2 block w-full min-w-0 rounded-md border border-border bg-bg-surface px-space-3 py-space-3 text-body text-text-primary placeholder:font-normal placeholder:text-text-muted focus-visible:border-brand-main focus-visible:outline-2 focus-visible:outline-focus-ring';
const ROW_CLS = 'grid gap-space-3 rounded-md bg-bg-page p-space-3 sm:grid-cols-2';
const COPY_BUTTON_CLS =
    'flex h-space-8 w-space-8 items-center justify-center rounded-md text-text-muted hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring';
const autoResizeTextareas = new WeakSet();
const textareaMaxHeightCache = new WeakMap();
const monthPickerSync = new WeakMap();

let copyFieldId = 0;
let selectFieldId = 0;

function el(tag, attrs = {}) {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, value));
    return node;
}

function createChevron(className) {
    const chevron = el('span', {
        'aria-hidden': 'true',
        class: `text-body font-normal text-text-muted ${className}`,
    });
    chevron.textContent = '▾';
    return chevron;
}

function resizeTextarea(textarea) {
    if (!textarea.getClientRects().length) return;
    textarea.style.height = 'auto';
    const borderHeight = textarea.offsetHeight - textarea.clientHeight;
    const naturalHeight = textarea.scrollHeight + borderHeight;
    const characters = [...textarea.value];
    const isOverLimit = characters.length > TEXTAREA_AUTO_GROW_LIMIT;
    let height = naturalHeight;

    if (isOverLimit) {
        const width = textarea.getBoundingClientRect().width;
        const content = characters.slice(0, TEXTAREA_AUTO_GROW_LIMIT).join('');
        const cached = textareaMaxHeightCache.get(textarea);
        if (cached?.width === width && cached.content === content) {
            height = Math.min(height, cached.height);
        } else {
            const measurement = textarea.cloneNode(false);
            measurement.removeAttribute('id');
            measurement.value = content;
            measurement.style.position = 'fixed';
            measurement.style.left = '-10000px';
            measurement.style.top = '0';
            measurement.style.visibility = 'hidden';
            measurement.style.width = `${width}px`;
            measurement.style.height = 'auto';
            measurement.style.minHeight = '0';
            measurement.style.maxHeight = 'none';
            measurement.style.overflowY = 'hidden';
            document.body.append(measurement);
            const measuredHeight =
                measurement.scrollHeight + measurement.offsetHeight - measurement.clientHeight;
            measurement.remove();
            textareaMaxHeightCache.set(textarea, { width, content, height: measuredHeight });
            height = Math.min(height, measuredHeight);
        }
    }

    textarea.style.height = `${height}px`;
    textarea.style.overflowY = isOverLimit ? 'auto' : 'hidden';
}

function initializeTextareaAutoResize(textarea) {
    if (autoResizeTextareas.has(textarea)) {
        resizeTextarea(textarea);
        return;
    }
    autoResizeTextareas.add(textarea);
    textarea.addEventListener('input', () => resizeTextarea(textarea));
    resizeTextarea(textarea);
}

function createCopyIcon() {
    const namespace = 'http://www.w3.org/2000/svg';
    const icon = document.createElementNS(namespace, 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '2.2');
    icon.setAttribute('stroke-linecap', 'square');
    icon.setAttribute('stroke-linejoin', 'miter');
    icon.setAttribute('aria-hidden', 'true');
    icon.setAttribute('focusable', 'false');
    icon.classList.add('h-6', 'w-6');
    const path = document.createElementNS(namespace, 'path');
    path.setAttribute(
        'd',
        'M11 2h6l4 4v9a2 2 0 0 1-2 2h-2M17 2v4h4M5 7h7l4 4v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Zm7 0v4h4',
    );
    icon.append(path);
    return icon;
}

function createCheckIcon() {
    const namespace = 'http://www.w3.org/2000/svg';
    const icon = document.createElementNS(namespace, 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '2.5');
    icon.setAttribute('stroke-linecap', 'round');
    icon.setAttribute('stroke-linejoin', 'round');
    icon.setAttribute('aria-hidden', 'true');
    icon.setAttribute('focusable', 'false');
    icon.classList.add('h-6', 'w-6', 'text-text-primary');
    const path = document.createElementNS(namespace, 'path');
    path.setAttribute('d', 'M5 12.5 10 17.5 20 7');
    icon.append(path);
    return icon;
}

function bindCopyButton(button, input) {
    if (button.dataset.copyBound) return;
    button.dataset.copyBound = 'true';
    button.append(createCopyIcon());
    const status = el('span', { class: 'sr-only', role: 'status' });
    button.after(status);
    let resetTimer;

    button.addEventListener('click', async () => {
        window.clearTimeout(resetTimer);
        try {
            await navigator.clipboard.writeText(input.value);
            status.textContent = '入力内容をコピーしました';
            button.title = 'コピーしました';
            button.replaceChildren(createCheckIcon());
            resetTimer = window.setTimeout(() => {
                button.replaceChildren(createCopyIcon());
                button.removeAttribute('title');
            }, 1500);
        } catch {
            status.textContent = '入力内容をコピーできませんでした';
            button.title = 'コピーできませんでした';
            button.replaceChildren(createCopyIcon());
            resetTimer = window.setTimeout(() => {
                button.removeAttribute('title');
            }, 2000);
        }
    });
}

function initializeStaticCopyButtons() {
    document.querySelectorAll('[data-copy-target]').forEach((button) => {
        const input = document.getElementById(button.dataset.copyTarget);
        if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
            bindCopyButton(button, input);
        }
    });
}

function createCopyButton(input, labelText) {
    const isTextarea = input.tagName === 'TEXTAREA';
    const button = el('button', {
        type: 'button',
        'aria-label': `${labelText}をコピー`,
        class: `${COPY_BUTTON_CLS} ${isTextarea ? '' : 'absolute right-0 top-1/2 -translate-y-1/2'}`,
    });
    return button;
}

function createEditableCombobox(
    options,
    labelText,
    value = '',
    {
        placeholder = '入力または選択',
        controlClass = 'relative mt-space-2',
        onSelect,
        numericMaxLength,
        numericMinValue,
        numericMaxValue,
        allowLeadingZero = false,
        initialScrollValue,
        unitSuffix,
        readOnly = false,
        editableOnlyForOption,
        clearValueForOption,
        preferBelow = false,
    } = {},
) {
    const optionItems = options.map((option) =>
        typeof option === 'string' ? { label: option, value: option } : option,
    );
    const control = el('div', { class: controlClass });
    const listId = `mypage-combobox-list-${++selectFieldId}`;
    const input = el('input', {
        type: 'text',
        role: 'combobox',
        'aria-label': labelText,
        'aria-autocomplete': 'list',
        'aria-expanded': 'false',
        'aria-controls': listId,
        placeholder,
        class: `${MONTH_CONTROL_CLS} block w-full pr-space-8`,
    });
    if (numericMaxLength) {
        input.inputMode = 'numeric';
        input.maxLength = numericMaxLength;
        input.addEventListener('beforeinput', (event) => {
            if (event.data !== null && !/^\d*$/.test(event.data)) {
                event.preventDefault();
                return;
            }

            if (event.data !== null && (numericMinValue !== undefined || numericMaxValue !== undefined)) {
                const start = input.selectionStart ?? input.value.length;
                const end = input.selectionEnd ?? start;
                const digits = input.value.replace(/\D/g, '');
                const digitStart = input.value.slice(0, start).replace(/\D/g, '').length;
                const digitEnd = input.value.slice(0, end).replace(/\D/g, '').length;
                const nextValue =
                    digits.slice(0, digitStart) + event.data + digits.slice(digitEnd);

                const isAllowedPrefix = allowLeadingZero && nextValue === '0';
                if (nextValue !== '' && !isAllowedPrefix) {
                    const number = Number(nextValue);
                    if (
                        (numericMinValue !== undefined && number < numericMinValue) ||
                        (numericMaxValue !== undefined && number > numericMaxValue)
                    ) {
                        event.preventDefault();
                    }
                }
            }
        });
    }
    let selectedOption = optionItems.find((option) => option.value === value || option.label === value) ?? null;
    let otherOptionSelected =
        editableOnlyForOption !== undefined && selectedOption?.value === editableOnlyForOption;
    input.value = selectedOption?.label ?? value;
    input.readOnly = readOnly && !otherOptionSelected;
    input.classList.toggle('caret-transparent', input.readOnly);
    input.dataset.selectionValid = String(value === '' || selectedOption !== null);

    const toggle = el('button', {
        type: 'button',
        'aria-label': `${labelText}の候補を表示`,
        class: 'absolute right-space-2 top-1/2 flex h-space-8 w-space-8 -translate-y-1/2 items-center justify-center',
    });
    toggle.append(createChevron(''));

    const list = el('div', {
        id: listId,
        role: 'listbox',
        'aria-label': `${labelText}の候補`,
        class: 'absolute left-0 top-full z-20 mt-space-1 max-h-48 w-full overflow-y-auto rounded-md border border-border bg-bg-surface shadow-md',
    });
    list.hidden = true;

    let filteredOptions = [];
    let applyingSelection = false;
    let lastAcceptedValue = input.value;

    function closeList() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
    }

    function chooseOption(option) {
        selectedOption = option;
        otherOptionSelected =
            editableOnlyForOption !== undefined && option.value === editableOnlyForOption;
        input.readOnly = readOnly && !otherOptionSelected;
        input.classList.toggle('caret-transparent', input.readOnly);
        input.dataset.selectionValid = 'true';
        input.value = option.value === clearValueForOption ? '' : option.label;
        lastAcceptedValue = input.value;
        applyingSelection = true;
        onSelect?.(option.value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        applyingSelection = false;
        closeList();
        input.focus();
    }

    function renderOptions(search = input.value) {
        const query = search.trim().toLocaleLowerCase();
        filteredOptions = optionItems.filter((option) =>
            option.label.toLocaleLowerCase().includes(query) ||
            option.value.toLocaleLowerCase().includes(query),
        );
        list.replaceChildren();

        filteredOptions.forEach((option) => {
            const selected = option.value === selectedOption?.value;
            const optionButton = el('button', {
                type: 'button',
                role: 'option',
                tabindex: '-1',
                'aria-selected': String(selected),
                class: `block w-full px-space-3 py-space-1 text-left text-body font-normal text-text-primary hover:bg-selected-bg focus-visible:outline-2 focus-visible:outline-focus-ring ${selected ? 'bg-selected-bg text-brand-main' : ''}`,
            });
            optionButton.textContent = option.label;
            optionButton.addEventListener('pointerdown', (event) => event.preventDefault());
            optionButton.addEventListener('click', () => chooseOption(option));
            list.append(optionButton);
        });

        list.hidden = filteredOptions.length === 0;
        if (!list.hidden) {
            list.style.removeProperty('max-height');
            const controlRect = control.getBoundingClientRect();
            const listHeight = list.getBoundingClientRect().height;
            const availableAbove = Math.max(0, controlRect.top - 4);
            const availableBelow = Math.max(0, window.innerHeight - controlRect.bottom - 4);
            const opensAbove =
                !preferBelow &&
                availableBelow < listHeight &&
                (availableAbove >= listHeight || availableAbove > availableBelow);
            const availableSpace = opensAbove ? availableAbove : availableBelow;

            list.classList.toggle('top-full', !opensAbove);
            list.classList.toggle('mt-space-1', !opensAbove);
            list.classList.toggle('bottom-full', opensAbove);
            list.classList.toggle('mb-space-1', opensAbove);
            if (availableSpace < listHeight) {
                list.style.maxHeight = `${availableSpace}px`;
            }
        }
        input.setAttribute('aria-expanded', String(!list.hidden));
        if (query === '') {
            const initialScrollIndex = filteredOptions.findIndex(
                (option) => option.value === initialScrollValue,
            );
            const options = list.querySelectorAll('[role="option"]');
            if (initialScrollIndex >= 0) {
                list.scrollTop = options[initialScrollIndex].offsetTop;
            } else {
                list.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
            }
        }
    }

    input.addEventListener('focus', () => renderOptions(initialScrollValue ? '' : undefined));
    input.addEventListener('input', () => {
        if (applyingSelection) return;

        if (numericMaxLength) {
            input.value = input.value.replace(/\D/g, '').slice(0, numericMaxLength);

            const isAllowedPrefix = allowLeadingZero && input.value === '0';
            if (input.value !== '' && !isAllowedPrefix) {
                const number = Number(input.value);
                if (
                    (numericMinValue !== undefined && number < numericMinValue) ||
                    (numericMaxValue !== undefined && number > numericMaxValue)
                ) {
                    input.value = lastAcceptedValue;
                    return;
                }
            }

            lastAcceptedValue = input.value;
        }

        const query = input.value.trim().toLocaleLowerCase();
        const exactOption = optionItems.find((option) =>
            option.label.toLocaleLowerCase() === query ||
            option.value.toLocaleLowerCase() === query,
        );
        if (exactOption) {
            chooseOption(exactOption);
            return;
        }

        selectedOption = null;
        input.dataset.selectionValid = String(input.value.trim() === '');
        onSelect?.(null);
        renderOptions();
    });
    input.addEventListener('blur', () => {
        window.setTimeout(() => {
            if (!control.contains(document.activeElement)) closeList();
        }, 0);
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Backspace' && unitSuffix && input.value.endsWith(unitSuffix)) {
            const suffixStart = input.value.length - unitSuffix.length;
            const caretAtEnd =
                input.selectionStart === input.value.length &&
                input.selectionEnd === input.value.length;
            const suffixSelected =
                input.selectionStart === suffixStart &&
                input.selectionEnd === input.value.length;
            if (caretAtEnd || suffixSelected) {
                event.preventDefault();
                input.value = input.value.slice(0, suffixStart);
                lastAcceptedValue = input.value;
                renderOptions(input.value);
                return;
            }
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (list.hidden) renderOptions('');
            list.querySelector('button[role="option"]')?.focus();
        } else if (event.key === 'Escape') {
            closeList();
        } else if (event.key === 'Enter' && !list.hidden) {
            const query = input.value.trim().toLocaleLowerCase();
            const exactOption = optionItems.find(
                (option) =>
                    option.label.toLocaleLowerCase() === query ||
                    option.value.toLocaleLowerCase() === query,
            );
            const option = exactOption ?? (filteredOptions.length === 1 ? filteredOptions[0] : null);
            if (option) {
                event.preventDefault();
                chooseOption(option);
            }
        }
    });
    list.addEventListener('keydown', (event) => {
        const optionButtons = [...list.querySelectorAll('button[role="option"]')];
        const currentIndex = optionButtons.indexOf(document.activeElement);
        let nextIndex;
        if (event.key === 'ArrowDown') {
            nextIndex = Math.min(optionButtons.length - 1, currentIndex + 1);
        } else if (event.key === 'ArrowUp') {
            nextIndex = Math.max(0, currentIndex - 1);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            closeList();
            input.focus();
        }
        if (nextIndex !== undefined) {
            event.preventDefault();
            optionButtons[nextIndex]?.focus();
        }
    });
    toggle.addEventListener('click', () => {
        const shouldOpen = list.hidden;
        input.focus();
        if (shouldOpen) renderOptions('');
        else closeList();
    });

    control.append(input, toggle, list);
    return {
        control,
        input,
        setValue(nextValue) {
            selectedOption = optionItems.find(
                (option) => option.value === nextValue || option.label === nextValue,
            ) ?? null;
            otherOptionSelected =
                editableOnlyForOption !== undefined &&
                selectedOption?.value === editableOnlyForOption;
            input.value = selectedOption?.label ?? nextValue;
            input.readOnly = readOnly && !otherOptionSelected;
            input.classList.toggle('caret-transparent', input.readOnly);
            lastAcceptedValue = input.value;
            input.dataset.selectionValid = String(nextValue === '' || selectedOption !== null);
        },
    };
}

function setMonthInputValue(input, value) {
    input.value = value ?? '';
    monthPickerSync.get(input)?.sync();
}

function initializeMonthPicker(input, labelText, { preferBelow = false } = {}) {
    if (monthPickerSync.has(input)) return;

    const picker = el('div', {
        class: 'relative mt-space-2 flex w-full gap-space-2 month-picker',
        'data-valid': 'true',
    });
    const currentYear = Math.min(
        Math.max(new Date().getFullYear(), MIN_MONTH_YEAR),
        MAX_MONTH_YEAR,
    );
    const years = Array.from(
        { length: MAX_MONTH_YEAR - MIN_MONTH_YEAR + 1 },
        (_, index) => MAX_MONTH_YEAR - index,
    );
    const yearOptions = years.map((year) => {
        const value = String(year);
        return { label: `${value}年`, value };
    });
    const monthOptions = Array.from({ length: 12 }, (_, index) => {
        const month = String(index + 1).padStart(2, '0');
        return { label: `${month}月`, value: month };
    });
    let selectedYear = null;
    let selectedMonth = '';

    const year = createEditableCombobox(yearOptions, `${labelText}の年を選択`, '', {
        placeholder: '年を選択',
        controlClass: 'relative min-w-0 flex-1',
        numericMaxLength: 4,
        initialScrollValue: String(currentYear),
        unitSuffix: '年',
        preferBelow,
        onSelect(value) {
            selectedYear = value ? Number(value) : null;
            commit();
        },
    });
    const month = createEditableCombobox(monthOptions, `${labelText}の月を選択`, '', {
        placeholder: '月を選択',
        controlClass: 'relative min-w-0 flex-1',
        numericMaxLength: 2,
        numericMinValue: 1,
        numericMaxValue: 12,
        allowLeadingZero: true,
        unitSuffix: '月',
        preferBelow,
        onSelect(value) {
            selectedMonth = value ?? '';
            commit();
        },
    });
    month.input.addEventListener('blur', () => {
        if (month.input.value === '0') {
            month.input.value = '';
            month.input.dispatchEvent(new Event('input', { bubbles: true }));
        } else if (/^[1-9]$/.test(month.input.value)) {
            selectedMonth = month.input.value.padStart(2, '0');
            month.setValue(selectedMonth);
            commit();
        }
    });

    function updateValidity() {
        const noDateParts = year.input.value.trim() === '' && month.input.value.trim() === '';
        const completeDate = selectedYear !== null && selectedMonth !== '';
        picker.dataset.valid = String(
            noDateParts ||
            (completeDate &&
                year.input.dataset.selectionValid === 'true' &&
                month.input.dataset.selectionValid === 'true'),
        );
    }

    function commit() {
        input.value = selectedYear !== null && selectedMonth !== ''
            ? `${selectedYear}-${selectedMonth}`
            : '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        updateValidity();
    }

    function syncFromInput() {
        const [yearValue, monthValue] = input.value.split('-');
        selectedYear = yearValue ? Number(yearValue) : null;
        selectedMonth = monthValue ?? '';
        year.setValue(yearValue ?? '');
        month.setValue(monthValue ?? '');
        updateValidity();
    }

    input.hidden = true;
    input.after(picker);
    picker.append(year.control, month.control);
    monthPickerSync.set(input, { sync: syncFromInput });
    syncFromInput();
}

function initializeMonthPickers(container, options = {}) {
    container.querySelectorAll('input[type="month"]').forEach((input) => {
        const labelText =
            input.getAttribute('aria-label') ??
            input.closest('fieldset')?.querySelector('legend')?.textContent?.trim() ??
            '年月';
        initializeMonthPicker(input, labelText, options);
    });
}

function labeledCombobox(labelText, combobox) {
    const wrap = el('div', { class: 'min-w-0' });
    const inputId = `mypage-combobox-${++selectFieldId}`;
    const label = el('label', {
        for: inputId,
        class: 'block text-caption font-bold text-text-secondary',
    });
    label.textContent = labelText;
    combobox.input.id = inputId;
    wrap.append(label, combobox.control);
    return wrap;
}

function qualificationStatusField(value = '') {
    const combobox = createEditableCombobox(
        QUALIFICATION_STATUSES,
        '資格の状態',
        value,
        {
            placeholder: '選択してください',
            controlClass: 'relative mt-space-2',
            readOnly: true,
            editableOnlyForOption: 'その他',
            clearValueForOption: 'その他',
            preferBelow: true,
        },
    );
    const field = labeledCombobox('状態', combobox);
    field.classList.add('w-full', 'sm:w-40', 'sm:flex-none');
    return field;
}

function labeledInput(labelText, input, { preferBelow = false } = {}) {
    if (input.type === 'month') {
        const fieldset = el('fieldset', { class: 'min-w-0' });
        const legend = el('legend', {
            class: 'block text-caption font-bold text-text-secondary',
        });
        legend.textContent = labelText;
        input.setAttribute('aria-label', labelText);
        input.min = input.min || `${MIN_MONTH_YEAR}-01`;
        input.max = input.max || `${MAX_MONTH_YEAR}-12`;
        fieldset.append(legend, input);
        initializeMonthPicker(input, labelText, { preferBelow });
        return fieldset;
    }

    const wrap = el('div', { class: 'min-w-0' });
    const label = el('label', { class: 'block text-caption font-bold text-text-secondary' });
    if (input.tagName === 'SELECT') {
        const inputId = input.id || `mypage-select-${++selectFieldId}`;
        input.id = inputId;
        label.setAttribute('for', inputId);
        label.textContent = labelText;
        input.className = `${MONTH_CONTROL_CLS} w-full appearance-none pr-space-8`;
        const control = el('div', { class: 'relative mt-space-2' });
        control.append(
            input,
            createChevron('pointer-events-none absolute right-space-3 top-1/2 -translate-y-1/2'),
        );
        wrap.append(label, control);
        return wrap;
    }

    const isCopyable =
        input.tagName === 'TEXTAREA' || (input.tagName === 'INPUT' && input.type === 'text');
    if (isCopyable) {
        const inputId = input.id || `mypage-copy-field-${++copyFieldId}`;
        input.id = inputId;
        label.setAttribute('for', inputId);
        label.textContent = labelText;
        input.classList.remove('mt-space-2', 'px-space-3');
        input.classList.add('pl-space-3', input.tagName === 'TEXTAREA' ? 'pr-space-3' : 'pr-space-8');
        const fieldHeader = el('div');
        fieldHeader.append(label);
        const button = createCopyButton(input, labelText);
        const isTextarea = input.tagName === 'TEXTAREA';
        const control = el('div', { class: isTextarea ? 'mt-space-2' : 'relative mt-space-2' });
        if (isTextarea) {
            fieldHeader.classList.add('flex', 'items-start', 'justify-between', 'gap-space-2');
            fieldHeader.append(button);
            control.append(input);
        } else {
            control.append(input, button);
        }
        bindCopyButton(button, input);
        wrap.append(fieldHeader, control);
        if (isTextarea) {
            initializeTextareaAutoResize(input);
        }
        return wrap;
    }

    const inputId = input.id || `mypage-field-${++selectFieldId}`;
    input.id = inputId;
    label.setAttribute('for', inputId);
    label.textContent = labelText;
    wrap.append(label, input);

    return wrap;
}

function profileRemoveButton(onRemove, label) {
    const button = el('button', {
        type: 'button',
        'aria-label': label,
        class: 'group absolute right-space-2 top-space-2 inline-flex h-10 w-10 items-center justify-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring disabled:cursor-not-allowed disabled:opacity-60',
    });
    const icon = el('span', {
        'aria-hidden': 'true',
        class: 'inline-flex h-6 w-6 items-center justify-center rounded-full text-subheading font-bold leading-none text-text-muted transition-colors group-hover:bg-border group-focus-visible:bg-border',
    });
    icon.textContent = '×';
    button.append(icon);
    button.addEventListener('click', onRemove);
    return button;
}

function valuesFromRow(row, fields) {
    return Object.fromEntries(
        fields.map((field) => [field, row.querySelector(`[data-field="${field}"]`)?.value ?? '']),
    );
}

function textOrNull(value) {
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
}

function countText(value) {
    return [...value].length;
}

let educationRows;
let qualificationsState;
let qualificationChoiceTouched = false;

export function initializeEducationRows(educations) {
    if (!educationRows) {
        const educationBox = document.getElementById('educations');
        initializeMonthPickers(educationBox);
        const initialTypeSelect = educationBox.querySelector('select[data-field="education_type"]');
        if (initialTypeSelect) {
            const educationType = createEditableCombobox(
                EDUCATION_TYPES,
                '学歴の区分',
                initialTypeSelect.value,
                { placeholder: '選択してください', readOnly: true },
            );
            educationType.input.dataset.field = 'education_type';
            initialTypeSelect.replaceWith(educationType.control);
        }

        function updateEducationButtons() {
            const rows = [...educationBox.querySelectorAll('.education-row')];
            rows.forEach((row) => {
                row.querySelector('[aria-label="この学歴を削除"]').disabled = rows.length === 1;
            });
            document.getElementById('btn-add-education').disabled = rows.length >= MAX_EDUCATIONS;
        }

        function removeEducationRow(row) {
            if (educationBox.querySelectorAll('.education-row').length > 1) {
                row.remove();
                updateEducationButtons();
            }
        }

        function fillEducationRow(row, item = {}) {
            ['school_name', 'department'].forEach((field) => {
                row.querySelector(`[data-field="${field}"]`).value = item[field] ?? '';
            });
            setMonthInputValue(
                row.querySelector('[data-field="enrollment_ym"]'),
                item.enrollment_ym ?? '',
            );
            setMonthInputValue(
                row.querySelector('[data-field="graduation_ym"]'),
                item.graduation_ym ?? '',
            );
        }

        function addEducationRow(item = {}, preserveExisting = false) {
            if (
                !preserveExisting &&
                educationBox.querySelectorAll('.education-row').length >= MAX_EDUCATIONS
            ) {
                return;
            }

            const row = el('div', { class: `education-row relative ${ROW_CLS}` });
            const school = el('input', {
                type: 'text',
                maxlength: LIMITS.school,
                placeholder: '例: 東京未来大学',
                class: INPUT_CLS,
            });
            school.value = item.school_name ?? '';
            school.dataset.field = 'school_name';
            const department = el('input', {
                type: 'text',
                maxlength: LIMITS.department,
                placeholder: '例: 経済学部 経済学科',
                class: INPUT_CLS,
            });
            department.value = item.department ?? '';
            department.dataset.field = 'department';
            const enrollment = el('input', { type: 'month', class: INPUT_CLS });
            enrollment.value = item.enrollment_ym ?? '';
            enrollment.dataset.field = 'enrollment_ym';
            const graduation = el('input', { type: 'hidden' });
            graduation.value = item.graduation_ym ?? '';
            graduation.dataset.field = 'graduation_ym';
            const educationType = createEditableCombobox(
                EDUCATION_TYPES,
                '学歴の区分',
                '',
                { placeholder: '選択してください', readOnly: true },
            );
            educationType.input.dataset.field = 'education_type';
            const remove = profileRemoveButton(() => removeEducationRow(row), 'この学歴を削除');
            row.append(
                labeledInput('学校名', school),
                labeledInput('学部・学科', department),
                labeledInput('年月', enrollment),
                labeledCombobox('区分', educationType),
                graduation,
                remove,
            );
            educationBox.append(row);
            updateEducationButtons();
        }

        const initialEducationRow = educationBox.querySelector('.education-row');
        initialEducationRow?.querySelector('[aria-label="この学歴を削除"]').addEventListener('click', () => {
            removeEducationRow(initialEducationRow);
        });
        document.getElementById('btn-add-education').addEventListener('click', () => addEducationRow());
        updateEducationButtons();

        educationRows = {
            box: educationBox,
            fill(items) {
                const saved = items ?? [];
                const initialRow = educationBox.querySelector('.education-row');
                if (initialRow) {
                    fillEducationRow(initialRow, saved[0] ?? {});
                    saved.slice(1).forEach((item) => addEducationRow(item, true));
                    updateEducationButtons();
                } else {
                    (saved.length > 0 ? saved : [{}]).forEach((item) => addEducationRow(item, true));
                }
            },
        };
    }

    if (educations !== undefined) {
        educationRows.fill(educations);
    }

    return educationRows.box;
}

export function initializeQualifications(qualifications, hasQualifications) {
    if (!qualificationsState) {
        const qualificationBox = document.getElementById('qualifications');
        const noQualifications = document.getElementById('has-qual-no');
        initializeMonthPickers(qualificationBox, { preferBelow: true });

        function applyQualificationState() {
            qualificationBox.querySelectorAll('input, select, button').forEach((input) => {
                input.disabled = noQualifications.checked;
            });
            document.getElementById('btn-add-qualification').disabled = noQualifications.checked;
        }

        function fillQualificationRow(row, item = {}) {
            row.querySelector('[data-field="name"]').value = item.name ?? '';
            setMonthInputValue(row.querySelector('[data-field="acquired_ym"]'), item.acquired_ym ?? '');
        }

        function initializeQualificationStatus(row) {
            const select = row.querySelector('[data-qualification-status]');
            if (!select) return;

            select.closest('fieldset').replaceWith(qualificationStatusField(select.value));
        }

        function addQualificationRow(item = {}) {
            const row = el('div', { class: 'qualification-row relative flex flex-col items-end gap-space-2 rounded-md bg-bg-page p-space-3 sm:flex-row sm:gap-space-4' });
            const name = el('input', {
                type: 'text',
                maxlength: LIMITS.qualification,
                placeholder: '資格名（40字以内）',
                'aria-label': '資格名',
                class: INPUT_CLS,
            });
            name.value = item.name ?? '';
            name.dataset.field = 'name';
            const acquired = el('input', {
                type: 'month',
                'aria-label': '取得年月',
                class: INPUT_CLS,
            });
            acquired.value = item.acquired_ym ?? '';
            acquired.dataset.field = 'acquired_ym';
            const remove = profileRemoveButton(() => {
                row.remove();
                applyQualificationState();
            }, 'この資格を削除');
            const nameField = labeledInput('資格名', name);
            nameField.classList.add('w-full', 'sm:flex-1');
            const statusField = qualificationStatusField();
            const acquiredField = labeledInput('取得年月', acquired, { preferBelow: true });
            acquiredField.classList.add('w-full', 'sm:w-64', 'sm:flex-none');
            row.append(
                nameField,
                acquiredField,
                statusField,
                remove,
            );
            qualificationBox.append(row);
        }

        qualificationBox.querySelectorAll('.qualification-row').forEach((row) => {
            initializeQualificationStatus(row);
            row.querySelector('[aria-label="この資格を削除"]').addEventListener('click', () => {
                row.remove();
                applyQualificationState();
            });
        });
        document.getElementById('btn-add-qualification').addEventListener('click', () => {
            addQualificationRow();
        });
        noQualifications.addEventListener('change', () => {
            qualificationChoiceTouched = true;
            applyQualificationState();
        });
        applyQualificationState();

        qualificationsState = {
            box: qualificationBox,
            noQualifications,
            fill(items, hasQualification) {
                const saved = items ?? [];
                const rows = [...qualificationBox.querySelectorAll('.qualification-row')];
                saved.forEach((item, index) => {
                    if (rows[index]) {
                        fillQualificationRow(rows[index], item);
                    } else {
                        addQualificationRow(item);
                    }
                });
                noQualifications.checked = hasQualification === false;
                qualificationChoiceTouched = false;
                applyQualificationState();
            },
        };
    }

    if (qualifications !== undefined || hasQualifications !== undefined) {
        qualificationsState.fill(qualifications ?? [], hasQualifications);
    }

    return qualificationsState;
}

export function initializeProfileTabs() {
    initializeStaticCopyButtons();
    document.querySelectorAll('#profile-form textarea').forEach(initializeTextareaAutoResize);

    const requiredTab = document.getElementById('tab-required');
    const optionalTab = document.getElementById('tab-optional');
    const requiredPanel = document.getElementById('panel-required');
    const optionalPanel = document.getElementById('panel-optional');

    function selectTab(selectedTab) {
        const isRequired = selectedTab === requiredTab;
        requiredTab.setAttribute('aria-selected', String(isRequired));
        optionalTab.setAttribute('aria-selected', String(!isRequired));
        requiredPanel.hidden = !isRequired;
        optionalPanel.hidden = isRequired;
        requiredTab.classList.toggle('border-brand-main', isRequired);
        requiredTab.classList.toggle('font-bold', isRequired);
        requiredTab.classList.toggle('text-brand-main', isRequired);
        requiredTab.classList.toggle('border-transparent', !isRequired);
        requiredTab.classList.toggle('text-text-muted', !isRequired);
        optionalTab.classList.toggle('border-brand-main', !isRequired);
        optionalTab.classList.toggle('font-bold', !isRequired);
        optionalTab.classList.toggle('text-brand-main', !isRequired);
        optionalTab.classList.toggle('border-transparent', isRequired);
        optionalTab.classList.toggle('text-text-muted', isRequired);
        if (!isRequired) {
            requestAnimationFrame(() => {
                optionalPanel.querySelectorAll('textarea').forEach(resizeTextarea);
            });
        }
    }

    requiredTab.addEventListener('click', () => selectTab(requiredTab));
    optionalTab.addEventListener('click', () => selectTab(optionalTab));
    [requiredTab, optionalTab].forEach((tab, index, tabs) => {
        tab.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            const nextTab = tabs[(index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
            nextTab.focus();
            selectTab(nextTab);
        });
    });
}

export function initializeLinksAndFreeEntries(links = [], freeEntries = []) {
    const linksBox = document.getElementById('links');
    const freeEntriesBox = document.getElementById('free-entries');

    function updateAddButton(buttonId, box) {
        document.getElementById(buttonId).disabled = box.children.length >= 5;
    }

    function addLinkRow(item = {}) {
        if (linksBox.children.length >= 5) return;
        const row = el('div', { class: `link-row relative ${ROW_CLS}` });
        const kind = createEditableCombobox(
            LINK_KINDS,
            'リンクの種別',
            item.kind ?? LINK_KINDS[0],
            {
                readOnly: true,
                editableOnlyForOption: 'その他',
                clearValueForOption: 'その他',
            },
        );
        kind.input.dataset.field = 'kind';
        const url = el('input', {
            type: 'text',
            inputmode: 'url',
            placeholder: 'https://',
            class: INPUT_CLS,
        });
        url.value = item.url ?? '';
        url.dataset.field = 'url';
        row.append(
            labeledCombobox('種別', kind),
            labeledInput('URL', url),
            profileRemoveButton(() => {
                row.remove();
                updateAddButton('btn-add-link', linksBox);
            }, 'このリンクを削除'),
        );
        linksBox.append(row);
        updateAddButton('btn-add-link', linksBox);
    }

    function addFreeEntry(item = {}) {
        if (freeEntriesBox.children.length >= 5) return;
        const row = el('div', { class: 'free-row relative grid gap-space-3 rounded-md bg-bg-page p-space-3' });
        const title = el('input', {
            type: 'text',
            maxlength: LIMITS.freeTitle,
            placeholder: 'タイトル（50字以内）',
            class: INPUT_CLS,
        });
        title.value = item.title ?? '';
        title.dataset.field = 'title';
        const content = el('textarea', {
            rows: 3,
            maxlength: LIMITS.freeContent,
            placeholder: '内容（1,000字以内）',
            class: TEXTAREA_CLS,
        });
        content.value = item.content ?? '';
        content.dataset.field = 'content';
        row.append(
            labeledInput('タイトル', title),
            labeledInput('本文', content),
            profileRemoveButton(() => {
                row.remove();
                updateAddButton('btn-add-free', freeEntriesBox);
            }, 'この自由記述を削除'),
        );
        freeEntriesBox.append(row);
        updateAddButton('btn-add-free', freeEntriesBox);
    }

    if (links.length === 0) {
        addLinkRow();
    } else {
        links.forEach(addLinkRow);
    }
    document.getElementById('btn-add-link').addEventListener('click', () => addLinkRow());
    updateAddButton('btn-add-link', linksBox);

    if (freeEntries.length === 0) {
        addFreeEntry();
    } else {
        freeEntries.forEach(addFreeEntry);
    }
    document.getElementById('btn-add-free').addEventListener('click', () => addFreeEntry());
    updateAddButton('btn-add-free', freeEntriesBox);

    return { linksBox, freeEntriesBox };
}

export default async function init() {
    const form = document.getElementById('profile-form');
    const errorBox = document.getElementById('form-error');
    const saveComplete = document.getElementById('save-complete');
    const loadError = document.getElementById('load-error');
    const saveButton = document.querySelector('[form="profile-form"]');

    // プロフィールの種類のタブと「保存」の操作バー（mypage.blade.php の mypage-toolbar）。固定されている間の見た目を切り替える
    setupStickyToolbar(document.getElementById('mypage-toolbar'));
    initializeProfileTabs();

    let profile;
    try {
        profile = await api('/api/v1/profile');
    } catch {
        loadError.hidden = false;
        form.hidden = true;
        // タブはフォームの外（操作バー）にあるため、フォームと一緒に隠す
        document.getElementById('mypage-tabs').hidden = true;
        saveButton.disabled = true;
        return;
    }

    const educationBox = initializeEducationRows(profile.academic_background);

    const textFields = [
        ['self-pr', 'self_pr', LIMITS.longText],
        ['gakuchika', 'gakuchika', LIMITS.longText],
        ['strengths', 'strengths', LIMITS.longText],
        ['weaknesses', 'weaknesses', LIMITS.longText],
        ['academic-other', 'extracurricular', LIMITS.longText],
        ['club', 'club_circle', LIMITS.longText],
        ['hobby', 'hobbies_skills', LIMITS.hobby],
    ];

    textFields.forEach(([id, key, limit]) => {
        const textarea = document.getElementById(id);
        textarea.value = profile[key] ?? '';
        textarea.maxLength = limit;
        initializeTextareaAutoResize(textarea);
        const counter = el('span', { class: 'mt-1 block text-right text-caption text-text-muted' });
        const updateCounter = () => {
            counter.textContent = `${countText(textarea.value)} / ${limit}字`;
        };
        textarea.addEventListener('input', updateCounter);
        updateCounter();
        textarea.after(counter);
    });

    const { box: qualificationBox, noQualifications } = initializeQualifications(
        profile.qualifications,
        profile.has_qualifications,
    );

    const { linksBox, freeEntriesBox } = initializeLinksAndFreeEntries(
        profile.links ?? [],
        profile.free_entries ?? [],
    );

    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
        errorBox.focus?.();
    }

    form.addEventListener('input', () => {
        errorBox.hidden = true;
        saveComplete.hidden = true;
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        errorBox.hidden = true;
        saveComplete.hidden = true;

        if ([...form.querySelectorAll('.month-picker')].some((picker) => picker.dataset.valid !== 'true')) {
            showError('年月は年と月を選択または入力してください');
            return;
        }

        const academic = [...educationBox.querySelectorAll('.education-row')]
            .map((row) => valuesFromRow(row, ['school_name', 'department', 'enrollment_ym', 'graduation_ym']))
            .filter((row) => Object.values(row).some((value) => value.trim() !== ''))
            .map((row) => ({
                school_name: textOrNull(row.school_name),
                department: textOrNull(row.department),
                enrollment_ym: row.enrollment_ym || null,
                graduation_ym: row.graduation_ym || null,
            }));
        const hasInvalidEducationType = [...educationBox.querySelectorAll('.education-row')]
            .some((row) => {
                const value = row.querySelector('[data-field="education_type"]').value.trim();
                return value !== '' && !EDUCATION_TYPES.includes(value);
            });
        if (hasInvalidEducationType) {
            showError('区分は候補から選択してください');
            return;
        }

        let qualificationRows = [...qualificationBox.querySelectorAll('.qualification-row')]
            .map((row) => valuesFromRow(row, ['name', 'acquired_ym']));
        const hasQualificationInput = qualificationRows.some(
            (row) => row.name.trim() !== '' || row.acquired_ym !== '',
        );
        if (noQualifications.checked && hasQualificationInput) {
            if (!window.confirm('入力した資格は削除されます。よろしいですか？')) return;
        }
        qualificationRows = qualificationRows
            .filter((row) => row.name.trim() !== '' || row.acquired_ym !== '')
            .map((row) => ({
                name: textOrNull(row.name),
                acquired_ym: row.acquired_ym || null,
            }));

        if (academic.some((row) =>
            countText(row.school_name ?? '') > LIMITS.school ||
            countText(row.department ?? '') > LIMITS.department
        )) {
            showError('学校名・学部学科は50字以内で入力してください');
            return;
        }
        if (qualificationRows.some((row) => countText(row.name ?? '') > LIMITS.qualification)) {
            showError(`${LIMITS.qualification}字以内で入力してください`);
            return;
        }
        const oversizedText = textFields.find(([id, , limit]) =>
            countText(document.getElementById(id).value) > limit,
        );
        if (oversizedText) {
            showError(`${oversizedText[2]}字以内で入力してください`);
            return;
        }
        const links = [...linksBox.querySelectorAll('.link-row')]
            .map((row) => valuesFromRow(row, ['kind', 'url']))
            .filter((row) => row.url.trim() !== '')
            .map((row) => ({ kind: row.kind, url: row.url.trim() }));
        if (links.some((link) => !LINK_KINDS.includes(link.kind))) {
            showError('リンクの種別は候補から選択してください');
            return;
        }
        if (links.some((link) => !/^https?:\/\//i.test(link.url))) {
            showError('URLは http:// または https:// で始まる形式で入力してください');
            return;
        }

        const freeEntries = [...freeEntriesBox.querySelectorAll('.free-row')]
            .map((row) => valuesFromRow(row, ['title', 'content']))
            .filter((row) => row.title.trim() !== '' || row.content.trim() !== '')
            .map((row) => ({
                title: textOrNull(row.title),
                content: textOrNull(row.content),
            }));
        if (freeEntries.some((entry) =>
            countText(entry.title ?? '') > LIMITS.freeTitle ||
            countText(entry.content ?? '') > LIMITS.freeContent
        )) {
            showError('自由記述のタイトルは50字以内、本文は1,000字以内で入力してください');
            return;
        }

        const hasQualifications = noQualifications.checked
            ? false
            : hasQualificationInput
              ? true
              : qualificationChoiceTouched
                ? true
                : profile.has_qualifications;
        const body = {
            academic_background: academic,
            has_qualifications: hasQualifications,
            qualifications: noQualifications.checked ? [] : qualificationRows,
            links,
            free_entries: freeEntries,
        };
        textFields.forEach(([id, key]) => {
            body[key] = textOrNull(document.getElementById(id).value);
        });

        saveButton.disabled = true;
        try {
            profile = await api('/api/v1/profile', { method: 'PUT', body });
            saveComplete.hidden = false;
            saveComplete.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (error) {
            showError(firstError(error) ?? '保存できませんでした。時間をおいて再度お試しください。');
        } finally {
            saveButton.disabled = false;
        }
    });
}

function firstError(error) {
    const errors = error?.errors ?? error?.body?.errors;
    if (errors && typeof errors === 'object') {
        const first = Object.values(errors).flat()[0];
        if (first) return first;
    }
    return error?.body?.detail ?? null;
}

if (document.body?.dataset.page === 'mypage' && !supabase) {
    setupStickyToolbar(document.getElementById('mypage-toolbar'));
    initializeProfileTabs();
    initializeEducationRows();
    initializeQualifications();
    initializeLinksAndFreeEntries();
}
