@once
<script>
    function inventoryTransferDestinationChanged(prefix) {
        const wrapper = document.querySelector(`[data-transfer-destination="${prefix}"]`);
        if (!wrapper) return;

        const type = wrapper.querySelector('input[type="radio"]:checked')?.value || 'room';
        const fields = {
            person: [document.getElementById(prefix + 'PersonField'), document.getElementById(prefix + 'CustodianId')],
            department: [document.getElementById(prefix + 'DepartmentField'), document.getElementById(prefix + 'DepartmentId')],
        };

        Object.entries(fields).forEach(([key, [field, select]]) => {
            const active = key === type;
            field?.classList.toggle('hidden', !active);
            if (select) {
                select.disabled = !active;
                select.required = active;
            }
        });

        const roomLabel = document.getElementById(prefix + 'RoomLabel');
        if (roomLabel) {
            roomLabel.textContent = type === 'room' ? 'Destination room' : 'Place it in (room)';
        }

        if (type === 'room') {
            const roomSelect = document.getElementById(prefix + 'RoomId');
            if (roomSelect?.dataset.autoFilled === '1') roomSelect.value = '';
            setInventoryTransferRoomLock(prefix, false);
            setInventoryTransferRoomHint(prefix, '', false);
        } else {
            inventoryTransferOwnerChanged(prefix);
        }
    }

    function inventoryTransferOwnerChanged(prefix) {
        const wrapper = document.querySelector(`[data-transfer-destination="${prefix}"]`);
        const type = wrapper?.querySelector('input[type="radio"]:checked')?.value || 'room';
        if (type === 'room') return;

        const ownerSelect = document.getElementById(prefix + (type === 'person' ? 'CustodianId' : 'DepartmentId'));
        const roomSelect = document.getElementById(prefix + 'RoomId');
        const option = ownerSelect?.selectedOptions[0];
        if (!roomSelect) return;

        if (roomSelect.dataset.autoFilled === '1') roomSelect.value = '';

        if (!option || !option.value) {
            setInventoryTransferRoomLock(prefix, false);
            setInventoryTransferRoomHint(prefix, '', false);
            return;
        }

        const homeRoomId = option.dataset.roomId || '';
        const homeRoomOption = homeRoomId
            ? Array.from(roomSelect.options).find((opt) => opt.value === homeRoomId)
            : null;

        if (!homeRoomOption) {
            setInventoryTransferRoomLock(prefix, false);
            setInventoryTransferRoomHint(prefix, 'No home room on file. Choose where it will be placed.', false);
            return;
        }

        const ownerName = option.textContent.split(' · ')[0].trim();
        roomSelect.value = homeRoomId;
        roomSelect.dataset.autoFilled = '1';
        setInventoryTransferRoomLock(prefix, true);
        setInventoryTransferRoomHint(prefix, `Uses ${ownerName}'s room: ${homeRoomOption.textContent.trim()}`, true);
    }

    function inventoryTransferUnlockRoom(prefix) {
        setInventoryTransferRoomLock(prefix, false);
        const roomSelect = document.getElementById(prefix + 'RoomId');
        if (roomSelect) {
            delete roomSelect.dataset.autoFilled;
            roomSelect.focus();
        }
        setInventoryTransferRoomHint(prefix, 'Room changed manually.', false);
    }

    function setInventoryTransferRoomLock(prefix, locked) {
        const roomSelect = document.getElementById(prefix + 'RoomId');
        const lockedInput = document.getElementById(prefix + 'RoomIdLocked');
        if (!roomSelect) return;

        if (!locked) delete roomSelect.dataset.autoFilled;
        roomSelect.disabled = locked;
        roomSelect.classList.toggle('bg-slate-50', locked);
        roomSelect.classList.toggle('text-slate-500', locked);
        if (lockedInput) {
            lockedInput.disabled = !locked;
            lockedInput.value = locked ? roomSelect.value : '';
        }
    }

    function setInventoryTransferRoomHint(prefix, text, showUnlock) {
        const hint = document.getElementById(prefix + 'RoomHint');
        const hintText = document.getElementById(prefix + 'RoomHintText');
        const unlock = document.getElementById(prefix + 'RoomUnlock');
        if (!hint) return;

        if (hintText) hintText.textContent = text;
        unlock?.classList.toggle('hidden', !showUnlock);
        hint.classList.toggle('hidden', !text);
        hint.classList.toggle('flex', !!text);
    }

    function resetInventoryTransferDestination(prefix) {
        const wrapper = document.querySelector(`[data-transfer-destination="${prefix}"]`);
        if (!wrapper) return;

        const roomRadio = wrapper.querySelector('input[type="radio"][value="room"]');
        if (roomRadio) roomRadio.checked = true;
        ['RoomId', 'CustodianId', 'DepartmentId'].forEach((suffix) => {
            const select = document.getElementById(prefix + suffix);
            if (select) select.value = '';
        });
        setInventoryTransferQuantity(prefix, null, null);
        inventoryTransferDestinationChanged(prefix);
    }

    function setInventoryTransferQuantity(prefix, trackingMode, stockQty) {
        const field = document.getElementById(prefix + 'QuantityField');
        const input = document.getElementById(prefix + 'Quantity');
        const available = document.getElementById(prefix + 'QuantityAvailable');
        const stock = Math.max(1, Number(stockQty) || 1);
        const isBulk = String(trackingMode || '') === 'Bulk' && stock > 1;

        if (!field || !input) return;

        field.classList.toggle('hidden', !isBulk);
        input.disabled = !isBulk;
        input.required = isBulk;
        input.min = '1';
        input.max = String(stock);
        input.value = isBulk ? String(stock) : '';
        if (available) available.textContent = String(stock);
    }

    function buildInventoryBatchTransferRows(container, template, items) {
        if (!container || !template) return;
        const prefixBase = template.dataset.prefixBase || 'batchRow';
        container.innerHTML = '';

        items.forEach((item, index) => {
            const prefix = prefixBase + index;
            const html = template.innerHTML
                .replaceAll('__INDEX__', String(index))
                .replaceAll('__PREFIX__', prefix);
            const holder = document.createElement('div');
            holder.innerHTML = html.trim();
            const row = holder.firstElementChild;
            if (!row) return;

            const nameEl = row.querySelector('[data-item-name]');
            if (nameEl) nameEl.textContent = item.name || 'Equipment';
            const tagEl = row.querySelector('[data-item-tag]');
            if (tagEl) tagEl.textContent = item.tag || 'No Asset Tag';
            const metaEl = row.querySelector('[data-item-meta]');
            if (metaEl) {
                const category = item.category || 'Uncategorized';
                const qty = item.qty === undefined || item.qty === null || item.qty === '' ? '1' : String(item.qty);
                metaEl.textContent = category + ' · Qty ' + qty;
            }
            const idInput = row.querySelector('[data-equipment-id]');
            if (idInput) idInput.value = String(item.id);

            container.appendChild(row);
            inventoryTransferDestinationChanged(prefix);
        });

        if (window.lucide) window.lucide.createIcons();
    }

    function applyFirstBatchDestinationToAll(container) {
        if (!container) return;
        const rows = Array.from(container.querySelectorAll('[data-batch-row]'));
        if (rows.length < 2) return;

        const first = rows[0];
        const type = first.querySelector('input[type="radio"]:checked')?.value || 'room';
        const room = first.querySelector('select[name$="[room_id]"]')?.value || '';
        const person = first.querySelector('select[name$="[custodian_id]"]')?.value || '';
        const department = first.querySelector('select[name$="[department_id]"]')?.value || '';
        const roomLocked = !!first.querySelector('select[name$="[room_id]"]')?.disabled;

        rows.slice(1).forEach((row) => {
            const radio = row.querySelector(`input[type="radio"][value="${type}"]`);
            if (radio) radio.checked = true;
            const prefix = row.getAttribute('data-transfer-destination');
            if (prefix) inventoryTransferDestinationChanged(prefix);

            const personSelect = row.querySelector('select[name$="[custodian_id]"]');
            if (personSelect && !personSelect.disabled) personSelect.value = person;
            const departmentSelect = row.querySelector('select[name$="[department_id]"]');
            if (departmentSelect && !departmentSelect.disabled) departmentSelect.value = department;
            if (prefix && type !== 'room') inventoryTransferOwnerChanged(prefix);

            if (prefix && type !== 'room' && !roomLocked) {
                setInventoryTransferRoomLock(prefix, false);
                setInventoryTransferRoomHint(prefix, '', false);
            }
            const roomSelect = row.querySelector('select[name$="[room_id]"]');
            if (roomSelect && !roomSelect.disabled) roomSelect.value = room;
        });
    }
</script>
@endonce
