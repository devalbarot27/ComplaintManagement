function helpSupportConstraints() {
    return {
        category: {
            presence: { allowEmpty: false, message: '^Category is required' }
        },
        title: {
            presence: { allowEmpty: false, message: '^Title is required' },
            length: { maximum: 255, message: '^Title cannot exceed 255 characters' }
        },
        description: {
            presence: { allowEmpty: false, message: '^Description is required' },
            length: { maximum: 4000, message: '^Description cannot exceed 4000 characters' }
        },
        qty: {
            presence: { allowEmpty: false, message: '^Qty is required' },
            numericality: {
                onlyInteger: true,
                greaterThanOrEqualTo: 0,
                lessThanOrEqualTo: 999999,
                message: '^Qty must be a whole number from 0 to 999999'
            }
        }
    };
}

function initHelpSupportFormValidation() {
    const form = document.getElementById('helpSupportForm');
    if (!form || typeof validate === 'undefined') {
        return;
    }

    function clearValidationState() {
        form.querySelectorAll('.validation-msg').forEach(function (msg) {
            msg.textContent = '';
        });
        form.querySelectorAll('.form-control').forEach(function (input) {
            input.classList.remove('is-invalid');
        });
    }

    function showErrors(errors) {
        clearValidationState();
        if (!errors) {
            return;
        }
        Object.keys(errors).forEach(function (field) {
            const input = form.querySelector('[name="' + field + '"]');
            const msg = form.querySelector('.validation-msg[data-field="' + field + '"]');
            if (input) {
                input.classList.add('is-invalid');
            }
            if (msg && errors[field]) {
                msg.textContent = errors[field][0];
            }
        });
    }

    form.addEventListener('submit', function (e) {
        const errors = validate(form, helpSupportConstraints()) || {};
        const fileInput = form.querySelector('[name="attachment"]');
        const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;

        if (hasFile && fileInput.files[0].size > 10 * 1024 * 1024) {
            errors.attachment = ['Attachment must be 10 MB or smaller.'];
        }

        if (Object.keys(errors).length) {
            e.preventDefault();
            showErrors(errors);
        }
    });
}

function helpSupportDatatableColumns() {
    const columns = [
        { data: 'id' },
        { data: 'category' },
        { data: 'title' },
        { data: 'qty' },
        { data: 'status' }
    ];
    if (window.helpSupportShowAddedBy) {
        columns.push({ data: 'added_by' });
    }
    columns.push(
        { data: 'created_at' },
        { data: 'resource', orderable: false, searchable: false },
        { data: 'actions', orderable: false, searchable: false }
    );
    return columns;
}

function initHelpSupportDatatable() {
    const $table = $('#helpSupportTable');
    if (!$table.length) {
        return null;
    }

    const columns = helpSupportDatatableColumns();
    const createdAtIndex = columns.findIndex(function (column) {
        return column.data === 'created_at';
    });

    const table = $table.DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: 'api/help_support_datatable.php',
            type: 'POST'
        },
        columns: columns,
        order: [[createdAtIndex >= 0 ? createdAtIndex : 0, 'desc']],
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
        language: {
            emptyTable: 'No Help & Support items found.',
            zeroRecords: 'No matching Help & Support items found.'
        }
    });

    document.getElementById('exportHelpSupportExcel')?.addEventListener('click', function () {
        const params = new URLSearchParams();
        const search = table.search();
        if (search) {
            params.set('search', search);
        }
        const order = table.order();
        if (order.length && columns[order[0][0]] && columns[order[0][0]].data) {
            params.set('order_column', columns[order[0][0]].data);
            params.set('order_dir', order[0][1] === 'asc' ? 'asc' : 'desc');
        }
        const query = params.toString();
        window.location.href = 'export_help_support.php' + (query ? '?' + query : '');
    });

    return table;
}

function showHelpSupportCurrentFile(record) {
    const wrap = document.getElementById('helpSupportCurrentFile');
    const hasAttachment = document.getElementById('helpSupportHasAttachment');
    const name = record && record.attachment_name ? record.attachment_name : '';
    const path = record && record.attachment_path ? record.attachment_path : '';

    if (name && path) {
        hasAttachment.value = '1';
        wrap.style.display = '';
        wrap.textContent = 'Current file: ';
        const link = document.createElement('a');
        link.href = path;
        link.target = '_blank';
        link.rel = 'noopener';
        link.textContent = name;
        wrap.appendChild(link);
        return;
    }

    hasAttachment.value = '0';
    wrap.style.display = 'none';
    wrap.textContent = '';
}

function fillHelpSupportForm(record) {
    const form = document.getElementById('helpSupportForm');
    if (!form || !record) {
        return;
    }

    document.getElementById('helpSupportRecordId').value = record.id || '';
    document.getElementById('helpSupportFormModeLabel').textContent = record.id
        ? 'Edit Help & Support'
        : 'Add Help & Support';
    document.getElementById('submitHelpSupportBtn').innerHTML = record.id
        ? '<i class="bi bi-check-lg"></i> Update Help & Support'
        : '<i class="bi bi-check-lg"></i> Save Help & Support';

    form.querySelector('[name="category"]').value = record.category || '';
    form.querySelector('[name="title"]').value = record.title || '';
    form.querySelector('[name="description"]').value = record.description || '';
    form.querySelector('[name="qty"]').value = record.qty !== undefined && record.qty !== null ? record.qty : '';
    form.querySelector('[name="attachment"]').value = '';
    showHelpSupportCurrentFile(record);
}

function resetHelpSupportForm() {
    const form = document.getElementById('helpSupportForm');
    if (!form) {
        return;
    }
    form.reset();
    document.getElementById('helpSupportRecordId').value = '';
    document.getElementById('helpSupportFormModeLabel').textContent = 'Add Help & Support';
    document.getElementById('submitHelpSupportBtn').innerHTML = '<i class="bi bi-check-lg"></i> Save Help & Support';
    showHelpSupportCurrentFile(null);
    form.querySelectorAll('.is-invalid').forEach(function (el) {
        el.classList.remove('is-invalid');
    });
    form.querySelectorAll('.validation-msg').forEach(function (el) {
        el.textContent = '';
    });
}

function openHelpSupportFormPanel() {
    document.getElementById('helpSupportFormCard').classList.add('show');
    document.getElementById('openHelpSupportForm').style.display = 'none';
    document.getElementById('closeHelpSupportForm').classList.add('show');
}

function closeHelpSupportFormPanel() {
    document.getElementById('helpSupportFormCard').classList.remove('show');
    document.getElementById('openHelpSupportForm').style.display = 'flex';
    document.getElementById('closeHelpSupportForm').classList.remove('show');
    resetHelpSupportForm();
}

function bootHelpSupportPage() {
    initHelpSupportFormValidation();
    initHelpSupportDatatable();

    document.getElementById('cancelHelpSupportForm')?.addEventListener('click', closeHelpSupportFormPanel);
    document.getElementById('closeHelpSupportForm')?.addEventListener('click', closeHelpSupportFormPanel);
    document.getElementById('openHelpSupportForm')?.addEventListener('click', function () {
        resetHelpSupportForm();
        openHelpSupportFormPanel();
    });

    const deliverModalEl = document.getElementById('helpSupportDeliverModal');
    const deliverModal = deliverModalEl && typeof bootstrap !== 'undefined'
        ? new bootstrap.Modal(deliverModalEl)
        : null;

    document.addEventListener('click', function (e) {
        const deliverBtn = e.target.closest('.deliver-help-support-btn');
        if (!deliverBtn || !deliverModal) {
            return;
        }
        const deliverId = document.getElementById('helpSupportDeliverId');
        const deliverRemarks = document.getElementById('helpSupportDeliverRemarks');
        if (deliverId) {
            deliverId.value = deliverBtn.getAttribute('data-id') || '';
        }
        if (deliverRemarks) {
            deliverRemarks.value = '';
            deliverRemarks.classList.remove('is-invalid');
        }
        const deliverRemarksError = document.getElementById('helpSupportDeliverRemarksError');
        if (deliverRemarksError) {
            deliverRemarksError.style.display = 'none';
        }
        deliverModal.show();
    });

    document.getElementById('helpSupportDeliverForm')?.addEventListener('submit', function (e) {
        const deliverRemarks = document.getElementById('helpSupportDeliverRemarks');
        const deliverRemarksError = document.getElementById('helpSupportDeliverRemarksError');
        if (!deliverRemarks || deliverRemarks.value.trim() !== '') {
            if (deliverRemarks) {
                deliverRemarks.classList.remove('is-invalid');
            }
            if (deliverRemarksError) {
                deliverRemarksError.style.display = 'none';
            }
            return;
        }
        e.preventDefault();
        deliverRemarks.classList.add('is-invalid');
        if (deliverRemarksError) {
            deliverRemarksError.style.display = 'block';
        }
        deliverRemarks.focus();
    });

    document.getElementById('helpSupportDeliverRemarks')?.addEventListener('input', function () {
        if (this.value.trim() === '') {
            return;
        }
        this.classList.remove('is-invalid');
        const deliverRemarksError = document.getElementById('helpSupportDeliverRemarksError');
        if (deliverRemarksError) {
            deliverRemarksError.style.display = 'none';
        }
    });

    document.addEventListener('click', function (e) {
        const editBtn = e.target.closest('.edit-help-support-btn');
        if (!editBtn) {
            return;
        }
        const id = editBtn.getAttribute('data-id');
        $.getJSON('api/help_support_get.php', { id: id })
            .done(function (record) {
                resetHelpSupportForm();
                fillHelpSupportForm(record);
                openHelpSupportFormPanel();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            })
            .fail(function () {
                alert('Failed to load record details.');
            });
    });

    setTimeout(function () { $('.alert-success').fadeOut(); }, 3000);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootHelpSupportPage);
} else {
    bootHelpSupportPage();
}