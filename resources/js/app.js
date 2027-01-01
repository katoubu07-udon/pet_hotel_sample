import $ from 'jquery';
import 'bootstrap';

// ページ内でjQueryを使えるようにする
window.$ = window.jQuery = $;
// ボタンを押したら確認メッセージを表示する
$(function () {
    $('#check-button').on('click', function () {
        $('#check-message').text('jQueryが動作しています。');
    });
});

const pickupFields = document.getElementById('pickup_at-fields');

if (pickupFields) {
    const menuSelect = document.getElementById('menu_id');
    const startFields = document.getElementById('start_at-fields');
    const cutImageFields = document.getElementById('cut-image-fields');
    const noStartTimes = document.getElementById('menu-no-start-times');

    const updateOptions = (select, isAllowed) => {
        const previous = select.value;
        for (const option of select.options) {
            const unavailable = option.value !== '' && !isAllowed(Number(option.value));
            option.disabled = unavailable;
            option.hidden = unavailable;
        }

        // ブラウザが別の選択肢を自動選択しないよう、無効になった値を空欄に戻す。
        const cleared = previous !== '' && !isAllowed(Number(previous));
        select.value = cleared ? '' : previous;
        return cleared;
    };

    const timeFields = (fieldset) => ({
        hour: fieldset.querySelector('select[name$="[hour]"]'),
        minute: fieldset.querySelector('select[name$="[minute]"]'),
        review: fieldset.querySelector('[data-time-review]'),
    });

    const start = timeFields(startFields);
    const pickup = timeFields(pickupFields);

    const updateTimeChoices = ({hour, minute, review}, first, last) => {
        const hourCleared = updateOptions(hour, (value) => value >= Math.floor(first / 60) && value <= Math.floor(last / 60));
        const minuteCleared = updateOptions(minute, (value) => {
            const time = Number(hour.value) * 60 + value;
            return hour.value !== '' && time >= first && time <= last;
        });

        if (hourCleared || minuteCleared) {
            review.hidden = false;
        } else if (hour.value !== '' && minute.value !== '') {
            review.hidden = true;
        }
    };

    const updateReservationFields = () => {
        const menu = menuSelect.selectedOptions[0];
        const requiresPickup = menu?.hasAttribute('data-requires-pickup') === true;
        pickupFields.hidden = !requiresPickup;
        pickupFields.disabled = !requiresPickup;
        if (cutImageFields) {
            cutImageFields.hidden = requiresPickup;
            cutImageFields.disabled = requiresPickup;
        }
        noStartTimes.hidden = menu?.dataset.startFirst !== undefined;
        updateTimeChoices(start, Number(menu?.dataset.startFirst), Number(menu?.dataset.startLast));
        updateTimeChoices(pickup, Number(pickupFields.dataset.timeFirst), Number(pickupFields.dataset.timeLast));
    };

    for (const select of [menuSelect, start.hour, start.minute, pickup.hour, pickup.minute]) {
        select.addEventListener('change', updateReservationFields);
    }
    window.addEventListener('pageshow', updateReservationFields);
    updateReservationFields();
}

const adminMenuType = document.getElementById('menu-type');

if (adminMenuType) {
    const updateMenuFields = () => {
        const isHotel = adminMenuType.value === 'hotel';
        for (const field of document.querySelectorAll('[data-duration-field], [data-capacity-field]')) {
            field.hidden = isHotel;
            field.querySelector('input').disabled = isHotel;
        }
        document.querySelector('[data-hotel-capacity-note]').hidden = !isHotel;
    };

    adminMenuType.addEventListener('change', updateMenuFields);
    window.addEventListener('pageshow', updateMenuFields);
    updateMenuFields();
}

const statusDialog = document.getElementById('reservation-status-dialog');

if (statusDialog && typeof statusDialog.showModal === 'function') {
    let pendingForm = null;

    for (const form of document.querySelectorAll('[data-reservation-status-form]')) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const {petName, startAt, endAt, currentStatus} = form.dataset;
            const nextStatus = form.elements.namedItem('status').selectedOptions[0].textContent;
            statusDialog.querySelector('[data-confirm-pet]').textContent = petName;
            statusDialog.querySelector('[data-confirm-time]').textContent = `${startAt} ～ ${endAt}`;
            statusDialog.querySelector('[data-confirm-status]').textContent = `${currentStatus} → ${nextStatus}`;
            statusDialog.returnValue = '';
            pendingForm = form;
            statusDialog.showModal();
        });
        form.querySelector('button[type="submit"]').disabled = false;
    }

    statusDialog.addEventListener('close', () => {
        const form = pendingForm;
        pendingForm = null;
        if (form && statusDialog.returnValue === 'confirm') {
            form.querySelector('button[type="submit"]').disabled = true;
            form.submit();
        }
    });

    window.addEventListener('pageshow', () => {
        for (const button of document.querySelectorAll('[data-reservation-status-form] button[type="submit"]')) {
            button.disabled = false;
        }
    });
}
