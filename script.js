
var currentUser      = null;
var parkingSlots     = []
var pendingSlotId    = null;
var pendingPaymentId = null;
var stkTimerHandle   = null;
var sessionTimer     = null;
var SESSION_TIMEOUT  = 1800; // seconds; overridden by server



function formatKES(amount) {
    return 'KES ' + parseFloat(amount).toLocaleString('en-KE', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
}

async function apiCall(url, method, data) {
    method = method || 'GET';
    var options = { method: method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' } };
    if (data && (method === 'POST' || method === 'PUT')) options.body = JSON.stringify(data);
    var response = await fetch(url, options);
    var result;
    try { result = await response.json(); } catch (e) { throw new Error('Server returned an invalid response.'); }
    if (result.status === 'error') throw new Error(result.message || 'An error occurred.');
    return result;
}



function resetSessionTimer(timeoutSeconds) {
    if (sessionTimer) clearTimeout(sessionTimer);
    if (!currentUser) return;
    var ms = (timeoutSeconds || SESSION_TIMEOUT) * 1000;
    sessionTimer = setTimeout(function () {
        handleLogout();
        showNotification('Session expired. You have been logged out due to inactivity.', 'error');
    }, ms);
}



async function handleLogin(email, password) {
    try {
        var result = await apiCall('login.php', 'POST', { email: email, password: password });
        currentUser = result.user;
        SESSION_TIMEOUT = result.session_timeout || 1800;
        resetSessionTimer(SESSION_TIMEOUT);
        updateAuthUI();
        hideAuthModal();
        await loadParkingSlots();
        if (currentUser.role === 'admin') {
            await loadAdminData();
            showAdminPanel();
            showNotification('Welcome Admin! You have full access.', 'success');
        } else {
            await loadUserReservations();
            showNotification('Login successful! Welcome back, ' + currentUser.name, 'success');
        }
    } catch (err) {
        showFormMessage('loginMessage', err.message, 'error');
    }
}

async function handleRegister(name, email, password) {
    try {
        await apiCall('register.php', 'POST', { name: name, email: email, password: password });
        showNotification('Registration successful! Please log in.', 'success');
        document.querySelector('[data-auth-form="login"]').click();
    } catch (err) {
        showFormMessage('registerMessage', err.message, 'error');
    }
}

function handleLogout() {
    currentUser = null;
    if (sessionTimer) { clearTimeout(sessionTimer); sessionTimer = null; }
    fetch('logout.php', { method: 'POST', credentials: 'same-origin' }).finally(function () {
        updateAuthUI();
        var resSection = document.getElementById('reservations-section');
        if (resSection) resSection.style.display = 'none';
        hideAdminPanel();
        loadParkingSlots();
        showNotification('Logged out successfully.', 'info');
    });
}

function updateAuthUI() {
    var loginBtn     = document.getElementById('loginPopupBtn');
    var userGreeting = document.getElementById('userGreeting');
    var greetingName = document.getElementById('greetingName');
    if (currentUser) {
        if (loginBtn)     loginBtn.style.display     = 'none';
        if (userGreeting) userGreeting.style.display = 'flex';
        if (greetingName) {
            greetingName.innerHTML = currentUser.name;
            if (currentUser.role === 'admin') greetingName.innerHTML += ' <span class="admin-badge">(Admin)</span>';
        }
    } else {
        if (loginBtn)     loginBtn.style.display     = 'block';
        if (userGreeting) userGreeting.style.display = 'none';
    }
}



async function loadParkingSlots() {
    try {
        var result = await apiCall('slots.php', 'GET');
        if (result.slots) { parkingSlots = result.slots; renderParkingGrid(); updateStats(); }
    } catch (err) { console.error('loadParkingSlots error:', err); }
}

function renderParkingGrid() {
    var grid = document.getElementById('parkingGrid');
    if (!grid) return;
    var zoneVal  = (document.getElementById('zoneFilter')         || {value:'all'}).value;
    var evVal    = (document.getElementById('evFilter')           || {value:'all'}).value;
    var availVal = (document.getElementById('availabilityFilter') || {value:'all'}).value;

    var filtered = parkingSlots.slice();
    if (zoneVal  !== 'all')    filtered = filtered.filter(function (s) { return s.zone === zoneVal; });
    if (evVal    === 'ev')     filtered = filtered.filter(function (s) { return s.has_ev_charging == 1; });
    else if (evVal === 'non-ev') filtered = filtered.filter(function (s) { return s.has_ev_charging == 0; });
    if (availVal === 'available') filtered = filtered.filter(function (s) { return !s.is_booked; });
    else if (availVal === 'booked') filtered = filtered.filter(function (s) { return  s.is_booked; });

    var countEl = document.getElementById('spotsCountDisplay');
    if (countEl) countEl.textContent = 'Showing ' + filtered.length + ' of ' + parkingSlots.length + ' spots';

    if (filtered.length === 0) {
        grid.innerHTML = '<div class="info-placeholder"><i class="fas fa-search"></i> No parking spots match your filters.</div>';
        return;
    }

    grid.innerHTML = filtered.map(function (slot) {
        var booked = slot.is_booked == 1;
        var actionBtn = '';
        if (!booked && currentUser && currentUser.role !== 'admin') {
            actionBtn = '<button class="reserve-btn" data-slot-id="' + slot.id + '">Reserve Now</button>';
        } else if (booked) {
            actionBtn = '<button class="reserve-btn" disabled>Unavailable</button>';
        } else if (!currentUser) {
            actionBtn = '<button class="reserve-btn" disabled>Login to Book</button>';
        } else {
            actionBtn = '<button class="reserve-btn" disabled>Admin Mode</button>';
        }
        return '<div class="parking-card ' + (booked ? 'booked' : '') + '">' +
            '<div class="slot-number">' + slot.slot_number + '</div>' +
            '<div class="slot-details">' +
                '<span class="zone-badge">Zone ' + slot.zone + '</span>' +
                (slot.has_ev_charging ? '<span class="ev-badge"><i class="fas fa-charging-station"></i> EV Ready</span>' : '') +
            '</div>' +
            '<div class="price">' + formatKES(slot.price) + '<span style="font-size:12px;">/hour</span></div>' +
            '<div class="status ' + (booked ? 'booked-status' : 'available') + '">' + (booked ? 'Booked' : 'Available') + '</div>' +
            actionBtn +
        '</div>';
    }).join('');

    document.querySelectorAll('.reserve-btn[data-slot-id]').forEach(function (btn) {
        btn.addEventListener('click', function () { showConfirmationModal(parseInt(btn.dataset.slotId)); });
    });
}

function updateStats() {
    var total     = parkingSlots.length;
    var available = parkingSlots.filter(function (s) { return !s.is_booked; }).length;
    var booked    = total - available;
    var el;
    el = document.getElementById('totalSpots');     if (el) el.textContent = total;
    el = document.getElementById('availableSpots'); if (el) el.textContent = available;
    el = document.getElementById('bookedSpots');    if (el) el.textContent = booked;
}



function showConfirmationModal(slotId) {
    var slot = parkingSlots.find(function (s) { return s.id == slotId; });
    if (!slot || slot.is_booked) return;
    pendingSlotId = slotId;

    var modal = document.getElementById('confirmModal');
    var confirmInfo = document.getElementById('confirmSlotInfo');
    confirmInfo.innerHTML =
        '<strong>' + slot.slot_number + '</strong> &mdash; Zone ' + slot.zone + '<br>' +
        'Rate: <strong>' + formatKES(slot.price) + '/hour</strong>';
    modal.style.display = 'flex';

    var confirmBtn = document.getElementById('confirmReserveBtn');
    var cancelBtn  = document.getElementById('cancelConfirmBtn');
    var closeBtn   = document.querySelector('.close-confirm-modal');

    function cleanup() {
        confirmBtn.removeEventListener('click', onConfirm);
        cancelBtn.removeEventListener('click',  onCancel);
        if (closeBtn) closeBtn.removeEventListener('click', onCancel);
    }
    function onConfirm() { modal.style.display = 'none'; cleanup(); openPaymentModal(slotId); }
    function onCancel()  { modal.style.display = 'none'; cleanup(); pendingSlotId = null; }

    confirmBtn.addEventListener('click', onConfirm);
    cancelBtn.addEventListener('click',  onCancel);
    if (closeBtn) closeBtn.addEventListener('click', onCancel);
}



function openPaymentModal(slotId) {
    var slot = parkingSlots.find(function (s) { return s.id == slotId; });
    if (!slot) return;
    pendingSlotId    = slotId;
    pendingPaymentId = null;
    resetPaymentModal();

    var slotInfo = document.getElementById('paySlotInfo');
    if (slotInfo) {
        slotInfo.innerHTML =
            '<div class="pay-slot-detail">' +
                '<span><i class="fas fa-parking"></i> <strong>' + slot.slot_number + '</strong></span>' +
                '<span><i class="fas fa-map-marker-alt"></i> Zone ' + slot.zone + '</span>' +
                '<span class="pay-amount" id="payAmountDisplay">' + formatKES(slot.price) + '/hour</span>' +
            '</div>';
    }

    
    var durSelect = document.getElementById('payDuration');
    if (durSelect) {
        durSelect.innerHTML = '';
        for (var h = 1; h <= 12; h++) {
            var opt = document.createElement('option');
            opt.value = h;
            opt.textContent = h + ' hour' + (h > 1 ? 's' : '') + ' — ' + formatKES(slot.price * h);
            durSelect.appendChild(opt);
        }
        durSelect.onchange = function () {
            var el = document.getElementById('payAmountDisplay');
            if (el) el.textContent = formatKES(slot.price * parseInt(durSelect.value)) + ' total';
        };
    }

    var modal = document.getElementById('paymentModal');
    if (modal) modal.style.display = 'flex';
}

function resetPaymentModal() {
    showPayStep(1);
    ['payPhone','payPlate'].forEach(function (id) { var el = document.getElementById(id); if (el) el.value = ''; });
    ['payStep1Message','payStep2Message'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) { el.textContent = ''; el.className = 'form-message'; }
    });
    if (stkTimerHandle) { clearInterval(stkTimerHandle); stkTimerHandle = null; }
}

function showPayStep(n) {
    for (var i = 1; i <= 3; i++) {
        var el = document.getElementById('payStep' + i);
        if (el) el.style.display = (i === n) ? 'block' : 'none';
    }
}

function closePaymentModal() {
    var modal = document.getElementById('paymentModal');
    if (modal) modal.style.display = 'none';
    if (stkTimerHandle) { clearInterval(stkTimerHandle); stkTimerHandle = null; }
    pendingSlotId = null; pendingPaymentId = null;
}

async function initiatePayment() {
    var phone = (document.getElementById('payPhone') || {}).value.trim();
    var plate = (document.getElementById('payPlate') || {}).value.trim().toUpperCase();
    var hours = parseInt((document.getElementById('payDuration') || {value:'1'}).value) || 1;

    if (!phone) { showFormMessage('payStep1Message', 'Please enter your M-Pesa number.', 'error'); return; }
    if (!plate) { showFormMessage('payStep1Message', 'Please enter your vehicle number plate.', 'error'); return; }

    var btn = document.getElementById('payInitiateBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...'; }

    try {
        var result = await apiCall('payment.php', 'POST', {
            action: 'initiate', slot_id: pendingSlotId,
            phone: phone, number_plate: plate, duration_hours: hours
        });
        pendingPaymentId = result.payment_id;
        showPayStep(2);
        var waitingText = document.getElementById('payWaitingText');
        if (waitingText) {
            waitingText.textContent = 'An M-Pesa prompt for ' + formatKES(result.amount) +
                ' has been sent to ' + phone + ' for slot ' + result.slot_number + ' (' + result.duration_hours + ' hour(s)).';
        }
        var seconds = 60;
        var countEl = document.getElementById('stkCountdown');
        if (countEl) countEl.textContent = seconds;
        stkTimerHandle = setInterval(function () {
            seconds--;
            if (countEl) countEl.textContent = seconds;
            if (seconds <= 0) {
                clearInterval(stkTimerHandle); stkTimerHandle = null;
                if (pendingPaymentId) apiCall('payment.php', 'POST', { action: 'cancel_payment', payment_id: pendingPaymentId });
                closePaymentModal();
                showNotification('Payment timed out. Your slot was not reserved.', 'error');
                loadParkingSlots();
            }
        }, 1000);
    } catch (err) {
        showFormMessage('payStep1Message', err.message, 'error');
    } finally {
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane"></i> Send STK Push'; }
    }
}

async function confirmPayment() {
    if (!pendingPaymentId) return;
    if (stkTimerHandle) { clearInterval(stkTimerHandle); stkTimerHandle = null; }

    var btn = document.getElementById('payConfirmBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Confirming...'; }

    try {
        var result = await apiCall('payment.php', 'POST', { action: 'confirm', payment_id: pendingPaymentId });
        showPayStep(3);
        var receiptBox = document.getElementById('payReceiptBox');
        if (receiptBox) {
            receiptBox.innerHTML =
                '<div class="receipt-row"><span>M-Pesa Ref:</span><strong>' + result.mpesa_receipt + '</strong></div>' +
                '<div class="receipt-row"><span>Reservation ID:</span><strong>#' + result.reservation_id + '</strong></div>' +
                '<div class="receipt-row"><span>Duration:</span><strong>' + result.duration_hours + ' hour(s)</strong></div>' +
                '<div class="receipt-row"><span>Expires:</span><strong>' + new Date(result.expires_at).toLocaleString() + '</strong></div>' +
                '<div class="receipt-row"><span>Amount Paid:</span><strong>' + formatKES(result.amount) + '</strong></div>' +
                '<div style="margin-top:12px;text-align:center;">' +
                    generateQRSVG(result.qr_token) +
                    '<p style="font-size:11px;color:#666;margin-top:4px;">Scan to verify ticket</p>' +
                '</div>' +
                '<button onclick="downloadPDFReceipt(' + result.reservation_id + ')" class="btn-secondary full-width" style="margin-top:12px;">' +
                    '<i class="fas fa-file-pdf"></i> Download PDF Receipt' +
                '</button>';
        }
        await loadParkingSlots();
        await loadUserReservations();
        showNotification('Slot reserved! M-Pesa Ref: ' + result.mpesa_receipt, 'success');
    } catch (err) {
        showFormMessage('payStep2Message', err.message, 'error');
        if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-check-circle"></i> I Have Entered My PIN'; }
    }
}

async function declinePayment() {
    if (stkTimerHandle) { clearInterval(stkTimerHandle); stkTimerHandle = null; }
    if (pendingPaymentId) {
        try { await apiCall('payment.php', 'POST', { action: 'cancel_payment', payment_id: pendingPaymentId }); } catch (e) {}
    }
    closePaymentModal();
    showNotification('Payment cancelled. Slot has NOT been reserved.', 'error');
    loadParkingSlots();
}



function generateQRSVG(token) {
    // Simple visual placeholder QR using token for a deterministic pattern
    var size = 100;
    var cells = 10;
    var cell  = size / cells;
    var rects = '';
    for (var i = 0; i < cells; i++) {
        for (var j = 0; j < cells; j++) {
            var charCode = token.charCodeAt((i * cells + j) % token.length) || 0;
            if ((charCode + i + j) % 2 === 0) {
                rects += '<rect x="' + (j * cell) + '" y="' + (i * cell) + '" width="' + cell + '" height="' + cell + '" fill="#000"/>';
            }
        }
    }
    // Add corner markers (QR style)
    var corners = [
        [0,0],[0,cell*7],[cell*7,0]
    ];
    corners.forEach(function(c) {
        rects += '<rect x="' + c[0] + '" y="' + c[1] + '" width="' + (cell*3) + '" height="' + (cell*3) + '" fill="#000" rx="2"/>';
        rects += '<rect x="' + (c[0]+cell) + '" y="' + (c[1]+cell) + '" width="' + cell + '" height="' + cell + '" fill="#fff"/>';
    });
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 ' + size + ' ' + size + '" style="border:3px solid #000;padding:4px;background:#fff;">' + rects + '</svg>';
}



async function downloadPDFReceipt(reservationId) {
    try {
        var result = await apiCall('payment.php?action=pdf_receipt&reservation_id=' + reservationId, 'GET');
        var r = result.receipt;
        var html = '<!DOCTYPE html><html><head><title>Park&Go Receipt</title>' +
            '<style>body{font-family:Arial,sans-serif;padding:40px;color:#222;}' +
            'h1{color:#1a5c3a;}.row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #eee;}' +
            '.label{color:#666;}.value{font-weight:bold;}' +
            '.header{text-align:center;margin-bottom:30px;}' +
            '.qr{text-align:center;margin-top:20px;}' +
            '@media print{button{display:none;}}' +
            '</style></head><body>' +
            '<div class="header"><h1>Park&Go</h1><h2>Parking Receipt</h2></div>' +
            '<div class="row"><span class="label">Reservation ID</span><span class="value">#' + r.id + '</span></div>' +
            '<div class="row"><span class="label">User</span><span class="value">' + r.user_name + '</span></div>' +
            '<div class="row"><span class="label">Email</span><span class="value">' + r.user_email + '</span></div>' +
            '<div class="row"><span class="label">Slot</span><span class="value">' + r.slot_number + ' — Zone ' + r.zone + '</span></div>' +
            '<div class="row"><span class="label">Number Plate</span><span class="value">' + (r.number_plate || '-') + '</span></div>' +
            '<div class="row"><span class="label">Duration</span><span class="value">' + r.duration_hours + ' hour(s)</span></div>' +
            '<div class="row"><span class="label">Amount Paid</span><span class="value">KES ' + parseFloat(r.amount || r.total_cost).toLocaleString() + '</span></div>' +
            '<div class="row"><span class="label">M-Pesa Ref</span><span class="value">' + (r.mpesa_receipt || '-') + '</span></div>' +
            '<div class="row"><span class="label">Booked At</span><span class="value">' + new Date(r.booked_at).toLocaleString() + '</span></div>' +
            '<div class="row"><span class="label">Expires At</span><span class="value">' + (r.expires_at ? new Date(r.expires_at).toLocaleString() : '-') + '</span></div>' +
            '<div class="row"><span class="label">Status</span><span class="value">' + r.status + '</span></div>' +
            '<div class="qr">' + generateQRSVG(r.qr_token || r.id.toString()) + '<p style="font-size:11px;">QR Ticket</p></div>' +
            '<div style="text-align:center;margin-top:20px;"><button onclick="window.print()" style="padding:10px 24px;background:#1a5c3a;color:#fff;border:none;border-radius:6px;cursor:pointer;">Print / Save as PDF</button></div>' +
            '</body></html>';

        var win = window.open('', '_blank');
        win.document.write(html);
        win.document.close();
        win.onload = function () { win.print(); };
    } catch (err) {
        showNotification('Could not load receipt: ' + err.message, 'error');
    }
}



async function loadUserReservations() {
    if (!currentUser || currentUser.role === 'admin') {
        var sec = document.getElementById('reservations-section');
        if (sec) sec.style.display = 'none';
        return;
    }
    try {
        var result    = await apiCall('booking.php', 'POST', { action: 'my_reservations' });
        var container = document.getElementById('reservationsListContainer');
        var section   = document.getElementById('reservations-section');

        if (!result.reservations || result.reservations.length === 0) {
            container.innerHTML = '<div class="info-placeholder"><i class="fas fa-calendar"></i> No active reservations. Book a spot above!</div>';
        } else {
            container.innerHTML = result.reservations.map(function (res) {
                var expires = res.expires_at ? '<p><i class="fas fa-clock"></i> Expires: ' + new Date(res.expires_at).toLocaleString() + '</p>' : '';
                return '<div class="reservation-item">' +
                    '<div class="reservation-info">' +
                        '<h4><i class="fas fa-parking"></i> ' + res.slot_number + '</h4>' +
                        '<p><i class="fas fa-map-marker-alt"></i> Zone ' + res.zone + '</p>' +
                        '<p><i class="fas fa-money-bill"></i> ' + formatKES(res.total_cost || res.price) + ' total (' + (res.duration_hours || 1) + 'h)</p>' +
                        (res.number_plate  ? '<p><i class="fas fa-car"></i> '     + res.number_plate  + '</p>' : '') +
                        (res.mpesa_receipt ? '<p><i class="fas fa-receipt"></i> Ref: ' + res.mpesa_receipt + '</p>' : '') +
                        expires +
                        '<p><i class="fas fa-calendar"></i> Booked: ' + new Date(res.booked_at).toLocaleString() + '</p>' +
                    '</div>' +
                    '<div style="display:flex;flex-direction:column;gap:8px;">' +
                        '<button class="cancel-reservation-btn" data-res-id="' + res.id + '">Cancel</button>' +
                        '<button class="pdf-receipt-btn" data-res-id="' + res.id + '" style="background:#e8f5e9;color:#1a5c3a;border:1px solid #1a5c3a;">' +
                            '<i class="fas fa-file-pdf"></i> Receipt' +
                        '</button>' +
                    '</div>' +
                '</div>';
            }).join('');
            document.querySelectorAll('.cancel-reservation-btn').forEach(function (btn) {
                btn.addEventListener('click', function () { cancelReservation(btn.dataset.resId); });
            });
            document.querySelectorAll('.pdf-receipt-btn').forEach(function (btn) {
                btn.addEventListener('click', function () { downloadPDFReceipt(btn.dataset.resId); });
            });
        }
        if (section) section.style.display = 'block';
    } catch (err) { console.error('loadUserReservations error:', err); }
}

async function cancelReservation(reservationId) {
    if (!confirm('Are you sure you want to cancel this reservation?')) return;
    try {
        await apiCall('booking.php', 'POST', { action: 'cancel', reservation_id: reservationId });
        await loadParkingSlots();
        await loadUserReservations();
        showNotification('Reservation cancelled successfully.', 'success');
    } catch (err) { showNotification(err.message, 'error'); }
}



async function loadReservationHistory() {
    var container = document.getElementById('historyListContainer');
    if (!container) return;
    container.innerHTML = '<div class="loading-spinner"><i class="fas fa-spinner fa-pulse"></i> Loading history...</div>';
    try {
        var result = await apiCall('booking.php', 'POST', { action: 'history' });
        if (!result.reservations || result.reservations.length === 0) {
            container.innerHTML = '<div class="info-placeholder"><i class="fas fa-history"></i> No booking history found.</div>';
            return;
        }
        var rows = result.reservations.map(function (res) {
            var statusClass = res.status === 'active' ? 'completed' : res.status;
            return '<tr>' +
                '<td>#' + res.id + '</td>' +
                '<td>' + res.slot_number + ' — Zone ' + res.zone + '</td>' +
                '<td>' + (res.duration_hours || 1) + 'h</td>' +
                '<td>' + formatKES(res.total_cost || res.price) + '</td>' +
                '<td>' + (res.number_plate || '-') + '</td>' +
                '<td>' + (res.mpesa_receipt || '-') + '</td>' +
                '<td><span class="status-badge ' + statusClass + '">' + res.status + '</span></td>' +
                '<td>' + new Date(res.booked_at).toLocaleString() + '</td>' +
                '<td>' + (res.expires_at ? new Date(res.expires_at).toLocaleString() : '-') + '</td>' +
                '<td>' +
                    (res.status === 'active'
                        ? '<button onclick="downloadPDFReceipt(' + res.id + ')" class="btn-icon" title="Receipt"><i class="fas fa-file-pdf"></i></button>'
                        : '-') +
                '</td>' +
            '</tr>';
        }).join('');
        container.innerHTML =
            '<div style="overflow-x:auto;">' +
            '<table class="data-table"><thead><tr>' +
            '<th>#</th><th>Slot/Zone</th><th>Duration</th><th>Cost</th>' +
            '<th>Plate</th><th>M-Pesa Ref</th><th>Status</th><th>Booked At</th><th>Expires</th><th>Receipt</th>' +
            '</tr></thead><tbody>' + rows + '</tbody></table></div>';
    } catch (err) {
        container.innerHTML = '<div class="info-placeholder">Failed to load history.</div>';
    }
}



function openProfileModal() {
    var modal = document.getElementById('profileModal');
    if (!modal) return;
    modal.style.display = 'flex';
    loadProfileData();
}

async function loadProfileData() {
    try {
        var result = await apiCall('profile.php?action=get', 'GET');
        var u = result.user;
        var el;
        el = document.getElementById('profileName');  if (el) el.value = u.name  || '';
        el = document.getElementById('profileEmail'); if (el) el.value = u.email || '';
        el = document.getElementById('profilePhone'); if (el) el.value = u.phone || '';
    } catch (err) { showNotification('Could not load profile.', 'error'); }
}

async function saveProfile() {
    var name  = (document.getElementById('profileName')  || {}).value.trim();
    var phone = (document.getElementById('profilePhone') || {}).value.trim();
    try {
        var result = await apiCall('profile.php', 'POST', { action: 'update', name: name, phone: phone });
        currentUser.name = result.name || name;
        updateAuthUI();
        showNotification('Profile updated successfully.', 'success');
    } catch (err) { showNotification(err.message, 'error'); }
}

async function changePassword() {
    var current = (document.getElementById('currentPassword') || {}).value;
    var newPw   = (document.getElementById('newPassword')     || {}).value;
    var confirm = (document.getElementById('confirmPassword') || {}).value;
    if (newPw !== confirm) { showNotification('New passwords do not match.', 'error'); return; }
    try {
        await apiCall('profile.php', 'POST', { action: 'change_password', current_password: current, new_password: newPw });
        showNotification('Password changed successfully.', 'success');
        document.getElementById('currentPassword').value = '';
        document.getElementById('newPassword').value     = '';
        document.getElementById('confirmPassword').value = '';
    } catch (err) { showNotification(err.message, 'error'); }
}


function showAdminPanel() { var p = document.getElementById('adminPanel'); if (p) p.style.display = 'block'; }
function hideAdminPanel() { var p = document.getElementById('adminPanel'); if (p) p.style.display = 'none'; }

async function loadAdminData() {
    if (!currentUser || currentUser.role !== 'admin') return;
    try {
        var stats = await apiCall('admin.php?action=stats', 'GET');
        if (stats.data) {
            var d = stats.data, el;
            el = document.getElementById('adminTotalUsers');        if (el) el.textContent = d.total_users        || 0;
            el = document.getElementById('adminTotalSlots');        if (el) el.textContent = d.available_slots    || 0;
            el = document.getElementById('adminTotalReservations'); if (el) el.textContent = d.total_reservations || 0;
            el = document.getElementById('adminTotalBookings');     if (el) el.textContent = d.total_bookings     || 0;
            el = document.getElementById('adminTotalRevenue');      if (el) el.textContent = formatKES(d.total_revenue || 0);
        }
        await loadAdminSpots();
        await loadAdminUsers();
        await loadAdminReservations();
    } catch (err) { console.error('Admin data error:', err); showNotification('Failed to load admin data.', 'error'); }
}

async function loadAdminSpots(search) {
    try {
        var url = 'admin.php?action=slots' + (search ? '&search=' + encodeURIComponent(search) : '');
        var result = await apiCall(url, 'GET');
        var grid = document.getElementById('adminSpotsGrid');
        if (!grid || !result.slots) return;
        grid.innerHTML = result.slots.map(function (slot) {
            return '<div class="admin-spot-card">' +
                '<div class="admin-spot-header">' +
                    '<strong>' + slot.slot_number + '</strong>' +
                    '<span class="status-badge ' + (slot.is_booked ? 'booked' : 'available') + '">' + (slot.is_booked ? 'Booked' : 'Available') + '</span>' +
                '</div>' +
                '<div class="admin-spot-details"><p>Zone: ' + slot.zone + '</p><p>Price: ' + formatKES(slot.price) + '/hour</p></div>' +
                '<div class="admin-spot-actions">' +
                    (slot.is_booked
                        ? '<button class="release-slot-btn" data-slot-id="' + slot.id + '" title="Force release slot"><i class="fas fa-unlock"></i> Release</button>'
                        : '<button class="delete-spot-btn" data-slot-id="' + slot.id + '"><i class="fas fa-trash"></i> Delete</button>'
                    ) +
                '</div>' +
            '</div>';
        }).join('');
        document.querySelectorAll('.delete-spot-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { deleteParkingSlot(btn.dataset.slotId); });
        });
        document.querySelectorAll('.release-slot-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { releaseSlot(btn.dataset.slotId); });
        });
    } catch (err) { console.error('loadAdminSpots error:', err); }
}

async function loadAdminUsers(search) {
    try {
        var url = 'admin.php?action=users' + (search ? '&search=' + encodeURIComponent(search) : '');
        var result = await apiCall(url, 'GET');
        var container = document.getElementById('adminUsersList');
        if (!container || !result.users) return;
        if (result.users.length === 0) { container.innerHTML = '<div class="info-placeholder">No users found.</div>'; return; }
        var rows = result.users.map(function (u) {
            return '<tr><td>' + u.id + '</td><td>' + u.name + '</td><td>' + u.email + '</td><td>' + u.role + '</td>' +
                '<td><button class="delete-user-btn" data-user-id="' + u.id + '"><i class="fas fa-trash"></i> Delete</button></td></tr>';
        }).join('');
        container.innerHTML = '<table class="data-table"><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Actions</th></tr></thead><tbody>' + rows + '</tbody></table>';
        document.querySelectorAll('.delete-user-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { deleteUser(btn.dataset.userId); });
        });
    } catch (err) { console.error('loadAdminUsers error:', err); }
}

async function loadAdminReservations(search) {
    try {
        var url = 'admin.php?action=reservations' + (search ? '&search=' + encodeURIComponent(search) : '');
        var result = await apiCall(url, 'GET');
        var container = document.getElementById('adminReservationsList');
        if (!container || !result.reservations) return;
        if (result.reservations.length === 0) { container.innerHTML = '<div class="info-placeholder">No reservations found.</div>'; return; }
        var rows = result.reservations.map(function (res) {
            var cancelBtn = res.status === 'active'
                ? '<button class="admin-cancel-res-btn" data-res-id="' + res.id + '"><i class="fas fa-times-circle"></i> Cancel</button>'
                : '-';
            var payStatus = res.payment_status
                ? '<span class="pay-badge ' + res.payment_status + '">' + res.payment_status + '</span>'
                : '<span class="pay-badge pending">unknown</span>';
            return '<tr>' +
                '<td>' + res.id + '</td>' +
                '<td>' + res.slot_number + '</td>' +
                '<td>' + (res.user_name || '-') + '</td>' +
                '<td>' + (res.phone_number || '-') + '</td>' +
                '<td>' + (res.number_plate || '-') + '</td>' +
                '<td>Zone ' + res.zone + '</td>' +
                '<td>' + (res.duration_hours || 1) + 'h</td>' +
                '<td>' + formatKES(res.total_cost || res.price) + '</td>' +
                '<td>' + payStatus + '</td>' +
                '<td>' + (res.mpesa_receipt || '-') + '</td>' +
                '<td>' + new Date(res.booked_at).toLocaleString() + '</td>' +
                '<td>' + (res.expires_at ? new Date(res.expires_at).toLocaleString() : '-') + '</td>' +
                '<td><span class="status-badge ' + res.status + '">' + res.status + '</span></td>' +
                '<td>' + cancelBtn + '</td>' +
            '</tr>';
        }).join('');
        container.innerHTML = '<div style="overflow-x:auto;"><table class="data-table"><thead><tr>' +
            '<th>ID</th><th>Slot</th><th>User</th><th>Phone</th><th>Plate</th><th>Zone</th>' +
            '<th>Duration</th><th>Amount</th><th>Payment</th><th>M-Pesa</th><th>Booked At</th><th>Expires</th><th>Status</th><th>Actions</th>' +
            '</tr></thead><tbody>' + rows + '</tbody></table></div>';
        document.querySelectorAll('.admin-cancel-res-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { adminCancelReservation(btn.dataset.resId); });
        });
    } catch (err) { console.error('loadAdminReservations error:', err); }
}

async function loadAdminRevenue() {
    var container = document.getElementById('adminRevenueContent');
    if (!container) return;
    container.innerHTML = '<div class="loading-spinner"><i class="fas fa-spinner fa-pulse"></i> Loading revenue data...</div>';
    try {
        var result = await apiCall('admin.php?action=revenue', 'GET');
        var s = result.summary;

        var summaryHtml =
            '<div class="revenue-summary">' +
                '<div class="rev-stat-card"><i class="fas fa-money-bill-wave"></i><div><h3>' + formatKES(s.total_collected || 0) + '</h3><p>Total Collected</p></div></div>' +
                '<div class="rev-stat-card completed"><i class="fas fa-check-circle"></i><div><h3>' + (s.completed_count || 0) + '</h3><p>Completed</p></div></div>' +
                '<div class="rev-stat-card pending"><i class="fas fa-clock"></i><div><h3>' + (s.pending_count || 0) + '</h3><p>Pending</p></div></div>' +
                '<div class="rev-stat-card cancelled"><i class="fas fa-times-circle"></i><div><h3>' + (s.cancelled_count || 0) + '</h3><p>Cancelled</p></div></div>' +
            '</div>';

        // Bar chart (SVG)
        var chartHtml = buildRevenueChart(result.chart_data || []);

        // Export button
        var exportBtn = '<div style="margin:12px 0;text-align:right;">' +
            '<a href="admin.php?action=export_csv" class="btn-secondary" style="display:inline-block;padding:8px 16px;text-decoration:none;">' +
            '<i class="fas fa-file-csv"></i> Export CSV</a></div>';

        var txRows = !result.transactions || result.transactions.length === 0
            ? '<tr><td colspan="10" style="text-align:center;padding:20px;">No transactions yet.</td></tr>'
            : result.transactions.map(function (t) {
                return '<tr>' +
                    '<td>' + t.id + '</td><td>' + t.user_name + '</td><td>' + t.phone_number + '</td>' +
                    '<td>' + t.number_plate + '</td><td>' + t.slot_number + ' / Zone ' + t.zone + '</td>' +
                    '<td>' + (t.duration_hours || 1) + 'h</td>' +
                    '<td>' + formatKES(t.amount) + '</td>' +
                    '<td><span class="pay-badge ' + t.payment_status + '">' + t.payment_status + '</span></td>' +
                    '<td>' + (t.mpesa_receipt || '-') + '</td>' +
                    '<td>' + new Date(t.created_at).toLocaleString() + '</td>' +
                '</tr>';
            }).join('');

        var tableHtml = '<div style="overflow-x:auto;margin-top:20px;"><table class="data-table">' +
            '<thead><tr><th>ID</th><th>User</th><th>Phone</th><th>Plate</th><th>Slot/Zone</th>' +
            '<th>Duration</th><th>Amount</th><th>Status</th><th>M-Pesa Ref</th><th>Initiated</th></tr></thead>' +
            '<tbody>' + txRows + '</tbody></table></div>';

        container.innerHTML = summaryHtml + chartHtml + exportBtn + tableHtml;
    } catch (err) {
        container.innerHTML = '<div class="info-placeholder"><i class="fas fa-exclamation-circle"></i> Failed to load revenue data.</div>';
    }
}

function buildRevenueChart(chartData) {
    if (!chartData || chartData.length === 0) return '<p style="color:#999;text-align:center;padding:20px;">No monthly revenue data yet.</p>';
    var maxRev = Math.max.apply(null, chartData.map(function (d) { return parseFloat(d.revenue) || 0; }));
    if (maxRev === 0) maxRev = 1;
    var w = 60, gap = 16, padLeft = 60, padBottom = 40, chartH = 180;
    var totalW = padLeft + chartData.length * (w + gap) + gap;
    var bars = chartData.map(function (d, i) {
        var rev    = parseFloat(d.revenue) || 0;
        var barH   = Math.max(4, (rev / maxRev) * chartH);
        var x      = padLeft + i * (w + gap) + gap;
        var y      = chartH - barH + 10;
        return '<g>' +
            '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + barH + '" fill="#1a5c3a" rx="4" opacity="0.85"/>' +
            '<text x="' + (x + w / 2) + '" y="' + (y - 4) + '" text-anchor="middle" font-size="10" fill="#333">KES ' + Math.round(rev).toLocaleString() + '</text>' +
            '<text x="' + (x + w / 2) + '" y="' + (chartH + 26) + '" text-anchor="middle" font-size="10" fill="#666">' + d.month + '</text>' +
        '</g>';
    }).join('');
    // Y axis
    var yLines = '';
    for (var i = 0; i <= 4; i++) {
        var yVal = Math.round((maxRev / 4) * i);
        var yPos = chartH + 10 - (i / 4) * chartH;
        yLines += '<line x1="' + (padLeft - 4) + '" y1="' + yPos + '" x2="' + totalW + '" y2="' + yPos + '" stroke="#eee" stroke-width="1"/>';
        yLines += '<text x="' + (padLeft - 8) + '" y="' + (yPos + 4) + '" text-anchor="end" font-size="9" fill="#999">' + yVal.toLocaleString() + '</text>';
    }
    return '<div style="margin:20px 0;"><h4 style="margin-bottom:8px;color:#333;"><i class="fas fa-chart-bar"></i> Monthly Revenue (Last 6 Months)</h4>' +
        '<svg width="100%" viewBox="0 0 ' + totalW + ' ' + (chartH + padBottom + 20) + '" xmlns="http://www.w3.org/2000/svg">' +
        yLines + bars +
        '</svg></div>';
}

async function addParkingSlot(slotData) {
    try {
        await apiCall('admin.php?action=add_slot', 'POST', slotData);
        await loadParkingSlots(); await loadAdminSpots(); await loadAdminData();
        showNotification('Parking slot added successfully.', 'success');
        return true;
    } catch (err) { showNotification(err.message, 'error'); return false; }
}

async function deleteParkingSlot(slotId) {
    if (!confirm('Are you sure you want to delete this parking spot?')) return;
    try {
        await apiCall('admin.php?action=delete_slot', 'POST', { slot_id: slotId });
        await loadParkingSlots(); await loadAdminSpots();
        showNotification('Parking slot deleted.', 'success');
    } catch (err) { showNotification(err.message, 'error'); }
}

async function releaseSlot(slotId) {
    if (!confirm('Force-release this slot? The current reservation will be cancelled.')) return;
    try {
        await apiCall('admin.php?action=release_slot', 'POST', { slot_id: slotId });
        await loadParkingSlots(); await loadAdminSpots(); await loadAdminData();
        showNotification('Slot released successfully.', 'success');
    } catch (err) { showNotification(err.message, 'error'); }
}

async function deleteUser(userId) {
    if (!confirm('Are you sure you want to delete this user?')) return;
    try {
        await apiCall('admin.php?action=delete_user', 'POST', { user_id: userId });
        await loadAdminUsers();
        showNotification('User deleted.', 'success');
    } catch (err) { showNotification(err.message, 'error'); }
}

async function adminCancelReservation(reservationId) {
    if (!confirm('Are you sure you want to cancel this reservation?')) return;
    try {
        await apiCall('booking.php', 'POST', { action: 'cancel', reservation_id: reservationId });
        await loadAdminReservations(); await loadParkingSlots();
        showNotification('Reservation cancelled.', 'success');
    } catch (err) { showNotification(err.message, 'error'); }
}

// ─── MODALS / UI HELPERS ─────────────────────────────────────────────────────

function showAuthModal() { var m = document.getElementById('authModal'); if (m) m.style.display = 'flex'; }
function hideAuthModal() {
    var m = document.getElementById('authModal'); if (m) m.style.display = 'none';
    var lf = document.getElementById('loginForm');    if (lf) lf.reset();
    var rf = document.getElementById('registerForm'); if (rf) rf.reset();
    ['loginMessage','registerMessage'].forEach(function (id) { var el = document.getElementById(id); if (el) el.textContent = ''; });
}

function showFormMessage(elementId, message, type) {
    var el = document.getElementById(elementId); if (!el) return;
    el.textContent = message; el.className = 'form-message ' + type;
    setTimeout(function () { el.textContent = ''; el.className = 'form-message'; }, 5000);
}

function showNotification(message, type) {
    var n     = document.createElement('div');
    n.className = 'notification ' + type;
    var icon  = type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle');
    var color = type === 'success' ? '#1a5c3a' : (type === 'error' ? '#c0392b' : '#2196F3');
    n.innerHTML = '<i class="fas ' + icon + '"></i> ' + message;
    n.style.cssText = 'position:fixed;top:100px;right:20px;background:#fff;padding:15px 20px;' +
        'border-radius:10px;box-shadow:0 5px 15px rgba(0,0,0,.2);z-index:3000;' +
        'animation:slideInRight .3s ease;border-left:4px solid ' + color + ';max-width:340px;';
    document.body.appendChild(n);
    setTimeout(function () {
        n.style.animation = 'slideOutRight .3s ease';
        setTimeout(function () { n.remove(); }, 300);
    }, 5000);
}



function setupEventListeners() {
    // Auth
    var loginBtn = document.getElementById('loginPopupBtn');
    if (loginBtn) loginBtn.addEventListener('click', showAuthModal);

    var logoutBtn = document.getElementById('logoutBtnNav');
    if (logoutBtn) logoutBtn.addEventListener('click', handleLogout);

    // Profile icon in nav
    var profileNavBtn = document.getElementById('profileNavBtn');
    if (profileNavBtn) profileNavBtn.addEventListener('click', openProfileModal);

    // Close modals
    document.querySelectorAll('.close-modal, .close-confirm-modal, .close-add-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            ['authModal','confirmModal','addSpotModal'].forEach(function (id) {
                var el = document.getElementById(id); if (el) el.style.display = 'none';
            });
        });
    });

    var closePayBtn = document.querySelector('.close-payment-modal');
    if (closePayBtn) closePayBtn.addEventListener('click', closePaymentModal);

    var closeProfileBtn = document.querySelector('.close-profile-modal');
    if (closeProfileBtn) closeProfileBtn.addEventListener('click', function () {
        var m = document.getElementById('profileModal'); if (m) m.style.display = 'none';
    });

    window.addEventListener('click', function (e) {
        ['authModal','confirmModal','addSpotModal'].forEach(function (id) {
            var el = document.getElementById(id); if (e.target === el) el.style.display = 'none';
        });
        var payModal = document.getElementById('paymentModal');
        if (e.target === payModal) closePaymentModal();
        var profileModal = document.getElementById('profileModal');
        if (e.target === profileModal) profileModal.style.display = 'none';
    });

    // Auth tabs
    document.querySelectorAll('.auth-tab-btn').forEach(function (tab) {
        tab.addEventListener('click', function () {
            var formType = tab.dataset.authForm;
            document.querySelectorAll('.auth-tab-btn').forEach(function (t) { t.classList.remove('active'); });
            tab.classList.add('active');
            var lf = document.getElementById('loginForm'),  rf = document.getElementById('registerForm'), mt = document.getElementById('modalTitle');
            if (lf) lf.classList.toggle('active-form', formType === 'login');
            if (rf) rf.classList.toggle('active-form', formType === 'register');
            if (mt) mt.textContent = formType === 'login' ? 'Login' : 'Register';
        });
    });

    // Login form
    var loginForm = document.getElementById('loginForm');
    if (loginForm) loginForm.addEventListener('submit', function (e) {
        e.preventDefault();
        handleLogin(document.getElementById('loginEmail').value, document.getElementById('loginPassword').value);
    });

    // Register form
    var registerForm = document.getElementById('registerForm');
    if (registerForm) registerForm.addEventListener('submit', function (e) {
        e.preventDefault();
        handleRegister(document.getElementById('regName').value, document.getElementById('regEmail').value, document.getElementById('regPassword').value);
    });

    // Payment buttons
    var payInitiateBtn = document.getElementById('payInitiateBtn');
    var payCancelStep1 = document.getElementById('payCancelStep1Btn');
    var payConfirmBtn  = document.getElementById('payConfirmBtn');
    var payDeclineBtn  = document.getElementById('payDeclineBtn');
    var payDoneBtn     = document.getElementById('payDoneBtn');

    if (payInitiateBtn) payInitiateBtn.addEventListener('click', initiatePayment);
    if (payCancelStep1) payCancelStep1.addEventListener('click', closePaymentModal);
    if (payConfirmBtn)  payConfirmBtn.addEventListener('click', confirmPayment);
    if (payDeclineBtn)  payDeclineBtn.addEventListener('click', declinePayment);
    if (payDoneBtn) payDoneBtn.addEventListener('click', function () {
        closePaymentModal();
        var sec = document.getElementById('reservations-section');
        if (sec) sec.scrollIntoView({ behavior: 'smooth' });
    });

    var plateInput = document.getElementById('payPlate');
    if (plateInput) plateInput.addEventListener('input', function () { this.value = this.value.toUpperCase(); });

    // Filters
    ['zoneFilter','evFilter','availabilityFilter'].forEach(function (id) {
        var el = document.getElementById(id); if (el) el.addEventListener('change', renderParkingGrid);
    });
    var resetFiltersBtn = document.getElementById('resetFiltersBtn');
    if (resetFiltersBtn) resetFiltersBtn.addEventListener('click', function () {
        ['zoneFilter','evFilter','availabilityFilter'].forEach(function (id) {
            var el = document.getElementById(id); if (el) el.value = 'all';
        });
        renderParkingGrid();
    });

    // Refresh reservations
    var refreshBtn = document.getElementById('refreshReservationsBtn');
    if (refreshBtn) refreshBtn.addEventListener('click', function () { loadUserReservations(); showNotification('Refreshed.', 'info'); });

    // Contact support
    var supportBtn = document.getElementById('contactSupportBtn');
    if (supportBtn) supportBtn.addEventListener('click', function () { showNotification('Support team will contact you shortly!', 'success'); });

    // Admin inner tabs
    document.querySelectorAll('.admin-tab-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var tabName = btn.dataset.adminTab;
            document.querySelectorAll('.admin-tab-btn').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            ['adminSpotsTab','adminUsersTab','adminReservationsTab','adminRevenueTab'].forEach(function (id) {
                var el = document.getElementById(id); if (el) el.classList.remove('active-admin-tab');
            });
            var map = { spots:'adminSpotsTab', users:'adminUsersTab', reservations:'adminReservationsTab', revenue:'adminRevenueTab' };
            var target = document.getElementById(map[tabName]);
            if (target) target.classList.add('active-admin-tab');
            if (tabName === 'revenue') loadAdminRevenue();
        });
    });

    // Admin search inputs
    var adminSearchSpots = document.getElementById('adminSearchSpots');
    if (adminSearchSpots) {
        var t; adminSearchSpots.addEventListener('input', function () {
            clearTimeout(t); var v = this.value;
            t = setTimeout(function () { loadAdminSpots(v); }, 300);
        });
    }
    var adminSearchUsers = document.getElementById('adminSearchUsers');
    if (adminSearchUsers) {
        var t2; adminSearchUsers.addEventListener('input', function () {
            clearTimeout(t2); var v = this.value;
            t2 = setTimeout(function () { loadAdminUsers(v); }, 300);
        });
    }
    var adminSearchReservations = document.getElementById('adminSearchReservations');
    if (adminSearchReservations) {
        var t3; adminSearchReservations.addEventListener('input', function () {
            clearTimeout(t3); var v = this.value;
            t3 = setTimeout(function () { loadAdminReservations(v); }, 300);
        });
    }

    // Add spot modal
    var addSpotBtn = document.getElementById('addSpotBtn');
    if (addSpotBtn) addSpotBtn.addEventListener('click', function () { var m = document.getElementById('addSpotModal'); if (m) m.style.display = 'flex'; });

    var addSpotForm = document.getElementById('addSpotForm');
    if (addSpotForm) addSpotForm.addEventListener('submit', function (e) {
        e.preventDefault();
        addParkingSlot({
            slot_number: document.getElementById('slotNumber').value,
            zone:        document.getElementById('slotZone').value,
            price:       parseFloat(document.getElementById('slotPrice').value)
        }).then(function (ok) {
            if (ok) {
                var m = document.getElementById('addSpotModal'); if (m) m.style.display = 'none';
                addSpotForm.reset();
            }
        });
    });

    // Close admin panel
    var closeAdminBtn = document.getElementById('closeAdminPanel');
    if (closeAdminBtn) closeAdminBtn.addEventListener('click', hideAdminPanel);

    // Profile modal buttons
    var saveProfileBtn = document.getElementById('saveProfileBtn');
    if (saveProfileBtn) saveProfileBtn.addEventListener('click', saveProfile);

    var changePasswordBtn = document.getElementById('changePasswordBtn');
    if (changePasswordBtn) changePasswordBtn.addEventListener('click', changePassword);

    // History tab button
    var historyTabBtn = document.getElementById('historyTabBtn');
    if (historyTabBtn) historyTabBtn.addEventListener('click', function () {
        var histSection = document.getElementById('history-section');
        if (histSection) {
            histSection.style.display = histSection.style.display === 'none' ? 'block' : 'none';
            if (histSection.style.display === 'block') loadReservationHistory();
        }
    });
}

function setupTabs() {
    var navLinks = document.querySelectorAll('.navigation a');
    var tabs     = document.querySelectorAll('.tab-content');
    navLinks.forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            var tabName = link.getAttribute('data-tab');
            navLinks.forEach(function (l) { l.classList.remove('active'); });
            link.classList.add('active');
            tabs.forEach(function (tab) {
                tab.classList.toggle('active-tab', tab.id === tabName + '-tab');
            });
            var resSection  = document.getElementById('reservations-section');
            var histSection = document.getElementById('history-section');
            if (tabName !== 'home') {
                if (resSection) resSection.style.display = 'none';
                hideAdminPanel();
            } else {
                if (currentUser && currentUser.role !== 'admin' && resSection) resSection.style.display = 'block';
                if (currentUser && currentUser.role === 'admin') showAdminPanel();
            }
            if (histSection && tabName !== 'home') histSection.style.display = 'none';
        });
    });
}


async function init() {
    try {
        var sessionData = await apiCall('Session_check.php', 'GET');
        if (sessionData.user) {
            currentUser = sessionData.user;
            SESSION_TIMEOUT = sessionData.session_timeout || 1800;
            updateAuthUI();
            resetSessionTimer(SESSION_TIMEOUT);
        }
    } catch (e) {
        if (e.message && e.message.includes('expired')) showNotification('Session expired. Please log in.', 'info');
    }

    await loadParkingSlots();

    if (currentUser) {
        if (currentUser.role === 'admin') {
            await loadAdminData(); showAdminPanel();
        } else {
            await loadUserReservations();
        }
    }

    setupEventListeners();
    setupTabs();
}

init();