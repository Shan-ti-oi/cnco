document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;

    const passwordInput = document.getElementById('password');
    const togglePassword = document.getElementById('togglePassword');
    const togglePasswordIcon = document.getElementById('togglePasswordIcon');
    const logoutBtn = document.getElementById('logoutBtn');

    if (togglePassword && passwordInput && togglePasswordIcon) {
        togglePassword.addEventListener('click', function () {
            const isPassword = passwordInput.getAttribute('type') === 'password';
            passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
            togglePasswordIcon.className = isPassword ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
        });
    }

    if (logoutBtn) {
        logoutBtn.addEventListener('click', function (event) {
            event.preventDefault();
            const href = logoutBtn.getAttribute('href');

            Swal.fire({
                title: 'Log Out',
                text: 'Are you sure you want to log out of the system?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes, log out',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#e3342f',
                cancelButtonColor: '#6c757d',
                reverseButtons: true
            }).then(function (result) {
                if (result.isConfirmed) {
                    window.location.href = href;
                }
            });
        });
    }

    const residentModal = document.getElementById('residentModal');
    const modalBackdrop = document.getElementById('modalBackdrop');
    const openAddResident = document.getElementById('openAddResident');
    const closeModalBtn = document.getElementById('closeModalBtn');
    const cancelModalBtn = document.getElementById('cancelModalBtn');
    const modalTitle = document.getElementById('modalTitle');
    const modalTitleIcon = document.getElementById('modalTitleIcon');

    const residentId = document.getElementById('resident_id');
    const lastName = document.getElementById('last_name');
    const firstName = document.getElementById('first_name');
    const middleName = document.getElementById('middle_name');
    const address = document.getElementById('address');
    const birthdate = document.getElementById('birthdate');
    const contact = document.getElementById('contact');
    const status = document.getElementById('status');

    if (contact) {
        contact.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 11);
        });
    }

    function resetResidentForm() {
        if (!residentId || !lastName || !firstName || !middleName || !address || !birthdate || !contact || !status) {
            return;
        }

        residentId.value = '';
        lastName.value = '';
        const suffixEl = document.getElementById('suffix');
        if (suffixEl) suffixEl.value = '';
        firstName.value = '';
        middleName.value = '';
        address.value = '';
        birthdate.value = '';
        const employmentEl = document.getElementById('employment');
        if (employmentEl) employmentEl.value = '';
        const educationEl = document.getElementById('educational_attainment');
        if (educationEl) educationEl.value = '';
        contact.value = '';
        status.value = '';
    }

    function setModalLoading(isLoading) {
        const submitBtn = residentModal ? residentModal.querySelector('button[type="submit"]') : null;
        if (submitBtn) {
            submitBtn.disabled = isLoading;
            const span = submitBtn.querySelector('span');
            if (span) span.textContent = isLoading ? 'Loading...' : 'Save';
        }
    }

    function populateForm(data) {
        if (residentId) residentId.value = data.id || '';
        if (lastName) lastName.value = data.last_name || '';
        const suffix = document.getElementById('suffix');
        if (suffix) suffix.value = data.suffix || '';
        if (firstName) firstName.value = data.first_name || '';
        if (middleName) middleName.value = data.middle_name || '';
        if (address) address.value = data.address || '';
        if (birthdate) birthdate.value = data.birthdate || '';
        const employment = document.getElementById('employment');
        if (employment) employment.value = data.employment || '';
        const educationalAttainment = document.getElementById('educational_attainment');
        if (educationalAttainment) educationalAttainment.value = data.educational_attainment || '';
        if (contact) contact.value = data.contact_number || '';
        if (status) status.value = data.status || '';
    }

    function openModal(mode, row) {
        if (!residentModal || !modalBackdrop) {
            return;
        }

        residentModal.classList.add('show');
        modalBackdrop.classList.add('show');
        body.classList.add('modal-open');

        if (mode === 'edit' && row) {
            if (modalTitle) {
                modalTitle.textContent = 'Edit Resident';
            }

            if (modalTitleIcon) {
                modalTitleIcon.className = 'fa-solid fa-user-pen';
            }

            resetResidentForm();
            setModalLoading(true);

            const id = row.dataset.id || '';

            fetch('index.php?action=get_resident&id=' + encodeURIComponent(id))
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Network error: ' + response.status);
                    }
                    return response.json();
                })
                .then(function (data) {
                    if (data.success) {
                        populateForm(data.resident);
                    } else {
                        alert('Could not load resident data: ' + (data.message || 'Unknown error.'));
                        closeModal();
                    }
                })
                .catch(function (error) {
                    alert('Failed to fetch resident data. Please try again.');
                    closeModal();
                })
                .finally(function () {
                    setModalLoading(false);
                });
        } else {
            if (modalTitle) {
                modalTitle.textContent = 'Add New Resident';
            }

            if (modalTitleIcon) {
                modalTitleIcon.className = 'fa-solid fa-user-plus';
            }

            resetResidentForm();
        }
    }

    function closeModal() {
        if (!residentModal || !modalBackdrop) {
            return;
        }

        residentModal.classList.remove('show');
        modalBackdrop.classList.remove('show');
        body.classList.remove('modal-open');
        clearFormErrors();
    }

    function clearFormErrors() {
        const errorBox = document.getElementById('formErrorBox');
        if (errorBox) {
            errorBox.innerHTML = '';
            errorBox.style.display = 'none';
        }
    }

    function showFormErrors(errors) {
        const errorBox = document.getElementById('formErrorBox');
        if (!errorBox) return;
        errorBox.innerHTML = errors.map(function (e) {
            return '<div>' + e.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
        }).join('');
        errorBox.style.display = '';
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function buildSearchBlob(r) {
        const fn = (r.first_name + ' ' + r.middle_name + ' ' + r.last_name).trim().toLowerCase();
        const ln = (r.last_name + ' ' + r.first_name + ' ' + r.middle_name).trim().toLowerCase();
        return (fn + ' ' + ln + ' ' + r.address + ' ' + r.birthdate + ' ' + r.status).toLowerCase();
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function statusCssClass(s) {
        return 'status-' + s.toLowerCase().replace(/ /g, '-');
    }

    function buildResidentRow(r) {
        const tr = document.createElement('tr');
        tr.className = 'resident-row';
        tr.dataset.id = r.id;
        tr.dataset.search = buildSearchBlob(r);
        tr.dataset.purok = r.address;
        tr.dataset.lastName = r.last_name;
        tr.dataset.suffix = r.suffix || '';
        tr.dataset.firstName = r.first_name;
        tr.dataset.middleName = r.middle_name;
        tr.dataset.address = r.address;
        tr.dataset.birthdate = r.birthdate;
        tr.dataset.employment = r.employment || '';
        tr.dataset.education = r.educational_attainment || '';
        tr.dataset.contact = r.contact_number;
        tr.dataset.status = r.status;

        const sfx = r.suffix ? ' ' + r.suffix : '';
        const fullName = r.last_name + sfx + ', ' + r.first_name + ' ' + r.middle_name;

        tr.innerHTML =
            '<td>' + escapeHtml(fullName) + '</td>' +
            '<td>' + escapeHtml(r.address) + '</td>' +
            '<td>' + escapeHtml(r.birthdate) + '</td>' +
            '<td>' + escapeHtml(r.employment || '—') + '</td>' +
            '<td>' + escapeHtml(r.educational_attainment || '—') + '</td>' +
            '<td>' + escapeHtml(r.contact_number || '—') + '</td>' +
            '<td><span class="status-badge ' + statusCssClass(r.status) + '">' + escapeHtml(r.status) + '</span></td>' +
            '<td>' +
                '<div class="action-buttons">' +
                    '<button type="button" class="mini-action edit-action editResidentBtn" title="Edit">' +
                        '<i class="fa-solid fa-pen-to-square"></i>' +
                    '</button>' +
                    '<form method="POST" class="delete-form">' +
                        '<input type="hidden" name="action" value="delete_resident">' +
                        '<input type="hidden" name="resident_id" value="' + escapeHtml(r.id) + '">' +
                        '<button type="submit" class="mini-action delete-action" title="Delete">' +
                            '<i class="fa-solid fa-trash"></i>' +
                        '</button>' +
                    '</form>' +
                '</div>' +
            '</td>';

        tr.querySelector('.editResidentBtn').addEventListener('click', function () {
            openModal('edit', tr);
        });

        return tr;
    }

    function updateResidentRow(tr, r) {
        tr.dataset.search = buildSearchBlob(r);
        tr.dataset.purok = r.address;
        tr.dataset.lastName = r.last_name;
        tr.dataset.suffix = r.suffix || '';
        tr.dataset.firstName = r.first_name;
        tr.dataset.middleName = r.middle_name;
        tr.dataset.address = r.address;
        tr.dataset.birthdate = r.birthdate;
        tr.dataset.employment = r.employment || '';
        tr.dataset.education = r.educational_attainment || '';
        tr.dataset.contact = r.contact_number;
        tr.dataset.status = r.status;

        const cells = tr.querySelectorAll('td');
        if (cells.length >= 7) {
            const sfx = r.suffix ? ' ' + r.suffix : '';
            cells[0].textContent = r.last_name + sfx + ', ' + r.first_name + ' ' + r.middle_name;
            cells[1].textContent = r.address;
            cells[2].textContent = r.birthdate;
            cells[3].textContent = r.employment || '—';
            cells[4].textContent = r.educational_attainment || '—';
            cells[5].textContent = r.contact_number || '—';
            cells[6].innerHTML = '<span class="status-badge ' + statusCssClass(r.status) + '">' + escapeHtml(r.status) + '</span>';
        }
    }

    if (openAddResident) {
        openAddResident.addEventListener('click', function () {
            openModal('add');
        });
    }

    if (closeModalBtn) {
        closeModalBtn.addEventListener('click', closeModal);
    }

    if (cancelModalBtn) {
        cancelModalBtn.addEventListener('click', closeModal);
    }

    if (modalBackdrop) {
        modalBackdrop.addEventListener('click', closeModal);
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeModal();
        }
    });

    const editButtons = document.querySelectorAll('.editResidentBtn');
    editButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const row = button.closest('.resident-row');
            openModal('edit', row);
        });
    });

    const searchInput = document.getElementById('searchInput');
    const purokFilter = document.getElementById('purokFilter');
    const perPageSelect = document.getElementById('perPageSelect');
    const tableBody = document.getElementById('residentTableBody');
    const rows = tableBody ? Array.from(tableBody.querySelectorAll('.resident-row')) : [];
    const emptyState = document.getElementById('emptyState');
    const tableInfo = document.getElementById('tableInfo');
    const totalResidentsStat = document.getElementById('totalResidentsStat');
    const filteredResultsStat = document.getElementById('filteredResultsStat');
    const currentPageStat = document.getElementById('currentPageStat');

    const firstPageBtn = document.getElementById('firstPageBtn');
    const prevPageBtn = document.getElementById('prevPageBtn');
    const nextPageBtn = document.getElementById('nextPageBtn');
    const lastPageBtn = document.getElementById('lastPageBtn');

    let currentPage = 1;

    function getFilteredRows() {
        const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const selectedPurok = purokFilter ? purokFilter.value : 'All Sitios';

        return rows.filter(function (row) {
            const searchBlob = row.dataset.search || '';
            const rowPurok = row.dataset.purok || '';

            const matchesKeyword = keyword === '' || searchBlob.includes(keyword);
            const matchesPurok = selectedPurok === 'All Sitios' || rowPurok === selectedPurok;

            return matchesKeyword && matchesPurok;
        });
    }

    function renderTable() {
        if (!tableBody) {
            return;
        }

        const filteredRows = getFilteredRows();
        const perPage = perPageSelect ? parseInt(perPageSelect.value, 10) : 10;
        const totalFiltered = filteredRows.length;
        const totalPages = Math.max(1, Math.ceil(totalFiltered / perPage));

        if (currentPage > totalPages) {
            currentPage = totalPages;
        }

        if (currentPage < 1) {
            currentPage = 1;
        }

        rows.forEach(function (row) {
            row.style.display = 'none';
        });

        const startIndex = totalFiltered === 0 ? 0 : (currentPage - 1) * perPage;
        const endIndex = totalFiltered === 0 ? 0 : Math.min(startIndex + perPage, totalFiltered);

        filteredRows.slice(startIndex, endIndex).forEach(function (row) {
            row.style.display = '';
        });

        if (emptyState) {
            emptyState.classList.toggle('show', totalFiltered === 0);
        }

        if (tableInfo) {
            if (totalFiltered === 0) {
                tableInfo.textContent = 'Showing 0 to 0 of 0 residents';
            } else {
                tableInfo.textContent = 'Showing ' + (startIndex + 1) + ' to ' + endIndex + ' of ' + totalFiltered + ' residents';
            }
        }

        if (totalResidentsStat) {
            totalResidentsStat.textContent = rows.length;
        }

        if (filteredResultsStat) {
            filteredResultsStat.textContent = totalFiltered;
        }

        if (currentPageStat) {
            currentPageStat.textContent = totalFiltered === 0 ? 1 : currentPage;
        }

        if (firstPageBtn) firstPageBtn.disabled = currentPage === 1 || totalFiltered === 0;
        if (prevPageBtn) prevPageBtn.disabled = currentPage === 1 || totalFiltered === 0;
        if (nextPageBtn) nextPageBtn.disabled = currentPage === totalPages || totalFiltered === 0;
        if (lastPageBtn) lastPageBtn.disabled = currentPage === totalPages || totalFiltered === 0;
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            currentPage = 1;
            renderTable();
        });
    }

    if (purokFilter) {
        purokFilter.addEventListener('change', function () {
            currentPage = 1;
            renderTable();
        });
    }

    if (perPageSelect) {
        perPageSelect.addEventListener('change', function () {
            currentPage = 1;
            renderTable();
        });
    }

    if (firstPageBtn) {
        firstPageBtn.addEventListener('click', function () {
            currentPage = 1;
            renderTable();
        });
    }

    if (prevPageBtn) {
        prevPageBtn.addEventListener('click', function () {
            currentPage -= 1;
            renderTable();
        });
    }

    if (nextPageBtn) {
        nextPageBtn.addEventListener('click', function () {
            currentPage += 1;
            renderTable();
        });
    }

    if (lastPageBtn) {
        lastPageBtn.addEventListener('click', function () {
            const filteredRows = getFilteredRows();
            const perPage = perPageSelect ? parseInt(perPageSelect.value, 10) : 10;
            currentPage = Math.max(1, Math.ceil(filteredRows.length / perPage));
            renderTable();
        });
    }

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form.classList.contains('delete-form')) return;
        event.preventDefault();

        Swal.fire({
            title: 'Delete Resident',
            text: 'Are you sure you want to delete this resident? This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#e3342f',
            cancelButtonColor: '#6c757d',
            reverseButtons: true
        }).then(function (result) {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });

    const residentForm = document.getElementById('residentForm');
    if (residentForm) {
        residentForm.addEventListener('submit', function (event) {
            event.preventDefault();

            const submitBtn = residentForm.querySelector('button[type="submit"]');
            const submitSpan = submitBtn ? submitBtn.querySelector('span') : null;

            if (submitBtn) submitBtn.disabled = true;
            if (submitSpan) submitSpan.textContent = 'Saving...';

            clearFormErrors();

            fetch('index.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(residentForm)
            })
            .then(function (response) {
                if (!response.ok) throw new Error('Network error: ' + response.status);
                return response.json();
            })
            .then(function (data) {
                if (!data.success) {
                    showFormErrors(data.errors || ['An error occurred. Please try again.']);
                    return;
                }

                const r = data.resident;

                if (data.mode === 'add') {
                    const newRow = buildResidentRow(r);
                    if (tableBody) {
                        tableBody.insertBefore(newRow, tableBody.firstChild);
                        rows.unshift(newRow);
                    }
                } else {
                    const existingRow = tableBody ? tableBody.querySelector('[data-id="' + r.id + '"]') : null;
                    if (existingRow) {
                        updateResidentRow(existingRow, r);
                    }
                }

                closeModal();
                currentPage = 1;
                renderTable();

                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: data.mode === 'add' ? 'Resident added successfully!' : 'Resident updated successfully!',
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true
                });
            })
            .catch(function () {
                showFormErrors(['Failed to save resident. Please try again.']);
            })
            .finally(function () {
                if (submitBtn) submitBtn.disabled = false;
                if (submitSpan) submitSpan.textContent = 'Save';
            });
        });
    }

    if (tableBody) {
        renderTable();
    }
});