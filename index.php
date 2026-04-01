<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

$slots = [];
try {
    $pdo   = Database::getConnection();
    $stmt  = $pdo->query('SELECT * FROM parking_slots ORDER BY slot_number ASC');
    $slots = $stmt->fetchAll();
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Park&Go | Parking Reservation System</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <header>
        <h2 class="logo">Park&Go.</h2>
        <nav class="navigation">
            <a href="#" data-tab="home" class="active">Home</a>
            <a href="#" data-tab="about">About</a>
            <a href="#" data-tab="services">Services</a>
            <a href="#" data-tab="contact">Contact</a>
            <button class="btnLogin-popup" id="loginPopupBtn">Login</button>
            <div class="user-greeting" id="userGreeting" style="display: none;">
                <i class="fas fa-user-circle" id="profileNavBtn" style="cursor:pointer;" title="My Profile"></i>
                <span id="greetingName"></span>
                <button id="logoutBtnNav" class="logout-small"><i class="fas fa-sign-out-alt"></i></button>
            </div>
        </nav>
    </header>

    <main class="main-container">

        
        <section id="home-tab" class="tab-content active-tab">
            <div class="hero-section">
                <h1>Reserve Your Parking Spot</h1>
                <p>Secure, fast, and convenient parking reservations</p>

                <div class="stats-cards">
                    <div class="stat-card">
                        <i class="fas fa-parking"></i>
                        <div class="stat-info">
                            <h3 id="totalSpots"><?php echo count($slots); ?></h3>
                            <p>Total Spots</p>
                        </div>
                    </div>
                    <div class="stat-card available-stat">
                        <i class="fas fa-check-circle"></i>
                        <div class="stat-info">
                            <h3 id="availableSpots"><?php echo count(array_filter($slots, function($s){ return !$s['is_booked']; })); ?></h3>
                            <p>Available Now</p>
                        </div>
                    </div>
                    <div class="stat-card booked-stat">
                        <i class="fas fa-clock"></i>
                        <div class="stat-info">
                            <h3 id="bookedSpots"><?php echo count(array_filter($slots, function($s){ return $s['is_booked']; })); ?></h3>
                            <p>Currently Booked</p>
                        </div>
                    </div>
                </div>

                <div class="filters-bar">
                    <div class="filter-group">
                        <label><i class="fas fa-map-marker-alt"></i> Zone:</label>
                        <select id="zoneFilter">
                            <option value="all">All Zones</option>
                            <option value="A">Zone A - Downtown</option>
                            <option value="B">Zone B - Business District</option>
                            <option value="C">Zone C - Shopping Center</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-charging-station"></i> EV Charging:</label>
                        <select id="evFilter">
                            <option value="all">All Spots</option>
                            <option value="ev">EV Charging Only</option>
                            <option value="non-ev">Standard Only</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-filter"></i> Availability:</label>
                        <select id="availabilityFilter">
                            <option value="all">All Spots</option>
                            <option value="available">Available Only</option>
                            <option value="booked">Booked Only</option>
                        </select>
                    </div>
                    <button id="resetFiltersBtn" class="btn-secondary"><i class="fas fa-redo-alt"></i> Reset</button>
                </div>

                <!--Admin-->
                <div id="adminPanel" class="admin-panel" style="display: none;">
                    <div class="admin-header">
                        <h2><i class="fas fa-user-shield"></i> Admin Dashboard</h2>
                        <button id="closeAdminPanel" class="close-admin-btn"><i class="fas fa-times"></i></button>
                    </div>
                    <div class="admin-stats" id="adminStats">
                        <div class="admin-stat-card">
                            <i class="fas fa-users"></i>
                            <div><h3 id="adminTotalUsers">0</h3><p>Total Users</p></div>
                        </div>
                        <div class="admin-stat-card">
                            <i class="fas fa-parking"></i>
                            <div><h3 id="adminTotalSlots">0</h3><p>Available Slots</p></div>
                        </div>
                        <div class="admin-stat-card">
                            <i class="fas fa-calendar-check"></i>
                            <div><h3 id="adminTotalReservations">0</h3><p>Total Reservations</p></div>
                        </div>
                        <div class="admin-stat-card">
                            <i class="fas fa-calendar-check"></i>
                            <div><h3 id="adminTotalBookings">0</h3><p>Total Bookings</p></div>
                        </div>
                        <div class="admin-stat-card revenue-card">
                            <i class="fas fa-money-bill-wave"></i>
                            <div><h3 id="adminTotalRevenue">KES 0</h3><p>Total Revenue</p></div>
                        </div>
                    </div>

                    <div class="admin-tabs">
                        <button class="admin-tab-btn active" data-admin-tab="spots">Manage Spots</button>
                        <button class="admin-tab-btn" data-admin-tab="users">Manage Users</button>
                        <button class="admin-tab-btn" data-admin-tab="reservations">All Reservations</button>
                        <button class="admin-tab-btn" data-admin-tab="revenue"><i class="fas fa-chart-line"></i> Revenue</button>
                    </div>

                    <div id="adminSpotsTab" class="admin-tab-content active-admin-tab">
                        <div class="admin-actions">
                            <button id="addSpotBtn" class="btn-primary"><i class="fas fa-plus"></i> Add New Spot</button>
                            <input type="text" id="adminSearchSpots" placeholder="&#xf002; Search slots..." style="padding:8px 12px;border:1px solid #ddd;border-radius:6px;margin-left:8px;">
                        </div>
                        <div id="adminSpotsGrid" class="admin-spots-grid"></div>
                    </div>

                    <div id="adminUsersTab" class="admin-tab-content">
                        <div style="padding:8px 0;"><input type="text" id="adminSearchUsers" placeholder="&#xf002; Search users by name or email..." style="padding:8px 12px;border:1px solid #ddd;border-radius:6px;width:100%;box-sizing:border-box;"></div>
                        <div id="adminUsersList" class="users-table-container"></div>
                    </div>

                    <div id="adminReservationsTab" class="admin-tab-content">
                        <div style="padding:8px 0;"><input type="text" id="adminSearchReservations" placeholder="&#xf002; Search by user, slot, plate..." style="padding:8px 12px;border:1px solid #ddd;border-radius:6px;width:100%;box-sizing:border-box;"></div>
                        <div id="adminReservationsList" class="reservations-table-container"></div>
                    </div>

                    <div id="adminRevenueTab" class="admin-tab-content">
                        <div id="adminRevenueContent" class="revenue-container">
                            <div class="loading-spinner"><i class="fas fa-spinner fa-pulse"></i> Loading revenue data...</div>
                        </div>
                    </div>
                </div>

                <div class="section-header">
                    <h3><i class="fas fa-th-large"></i> Parking Spots</h3>
                    <span class="spots-count" id="spotsCountDisplay">
                        Showing <?php echo count($slots); ?> spots
                    </span>
                </div>

                <div class="parking-grid" id="parkingGrid">
                    <?php if (empty($slots)): ?>
                        <div class="loading-spinner"><i class="fas fa-spinner fa-pulse"></i> Loading parking spots...</div>
                    <?php else: ?>
                        <?php foreach ($slots as $slot): ?>
                            <?php $booked = (int)$slot['is_booked'] === 1; ?>
                            <div class="parking-card <?php echo $booked ? 'booked' : ''; ?>">
                                <div class="slot-number"><?php echo htmlspecialchars($slot['slot_number']); ?></div>
                                <div class="slot-details">
                                    <span class="zone-badge">Zone <?php echo htmlspecialchars($slot['zone']); ?></span>
                                </div>
                                <div class="price">
                                    KES <?php echo number_format($slot['price'], 0); ?>
                                    <span style="font-size:12px;">/hour</span>
                                </div>
                                <div class="status <?php echo $booked ? 'booked-status' : 'available'; ?>">
                                    <?php echo $booked ? 'Booked' : 'Available'; ?>
                                </div>
                                <?php if (!$booked): ?>
                                    <button class="reserve-btn" disabled>Login to Book</button>
                                <?php else: ?>
                                    <button class="reserve-btn" disabled>Unavailable</button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            </div>
        </section>

        
        <section id="reservations-section" class="reservations-section" style="display: none;">
            <div class="reservation-header">
                <h2><i class="fas fa-ticket-alt"></i> My Active Reservations</h2>
                <div style="display:flex;gap:8px;">
                    <button id="historyTabBtn" class="btn-icon"><i class="fas fa-history"></i> History</button>
                    <button id="refreshReservationsBtn" class="btn-icon"><i class="fas fa-sync-alt"></i> Refresh</button>
                </div>
            </div>
            <div id="reservationsListContainer" class="reservations-list">
                <div class="info-placeholder">No reservations yet. Book a spot from the grid above.</div>
            </div>
        </section>

        
        <!-- Reservation History -->
        <section id="history-section" style="display:none;" class="reservations-section">
            <div class="reservation-header">
                <h2><i class="fas fa-history"></i> Booking History</h2>
                <button id="historyTabBtn" class="btn-icon"><i class="fas fa-times"></i> Close</button>
            </div>
            <div id="historyListContainer" class="reservations-list">
                <div class="info-placeholder">Click "Booking History" to load.</div>
            </div>
        </section>

        <section id="about-tab" class="tab-content">
            <div class="info-page">
                <h2><i class="fas fa-info-circle"></i> About Park&Go</h2>
                <p>Park&Go is a modern parking reservation system designed to make parking effortless. With real-time availability, secure reservations, and multiple zones, finding a parking spot has never been easier.</p>
                <p>Our system allows users to reserve parking spots in advance, filter by zone and EV charging availability, and manage all reservations from the comfort of your device.</p>
                <div class="features-grid">
                    <div class="feature"><i class="fas fa-clock"></i> 24/7 Availability</div>
                    <div class="feature"><i class="fas fa-shield-alt"></i> Secure Booking</div>
                    <div class="feature"><i class="fas fa-bolt"></i> EV Charging Ready</div>
                    <div class="feature"><i class="fas fa-headset"></i> 24/7 Support</div>
                </div>
            </div>
        </section>

        
        <section id="services-tab" class="tab-content">
            <div class="info-page">
                <h2><i class="fas fa-concierge-bell"></i> Our Services</h2>
                <div class="services-list">
                    <div class="service-card">
                        <i class="fas fa-parking"></i>
                        <h3>Smart Parking</h3>
                        <p>Real-time availability and instant reservations</p>
                    </div>
                    <div class="service-card">
                        <i class="fas fa-charging-station"></i>
                        <h3>EV Charging Stations</h3>
                        <p>Dedicated spots with electric vehicle charging</p>
                    </div>
                    <div class="service-card">
                        <i class="fas fa-calendar-alt"></i>
                        <h3>Advance Booking</h3>
                        <p>Reserve days or weeks in advance</p>
                    </div>
                    <div class="service-card">
                        <i class="fas fa-history"></i>
                        <h3>Reservation History</h3>
                        <p>Track all your past and upcoming bookings</p>
                    </div>
                </div>
            </div>
        </section>

        
        <section id="contact-tab" class="tab-content">
            <div class="info-page">
                <h2><i class="fas fa-envelope"></i> Contact Us</h2>
                <div class="contact-info">
                    <p><i class="fas fa-phone"></i> +254 700 123 456</p>
                    <p><i class="fas fa-envelope"></i> support@parkandgo.co.ke</p>
                    <p><i class="fas fa-map-marker-alt"></i> 00100 Nairobi, Kenya</p>
                </div>
                <button class="btn-primary" id="contactSupportBtn"><i class="fas fa-headset"></i> Contact Support</button>
            </div>
        </section>

    </main>

    
    <div id="authModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Login</h3>
                <span class="close-modal">&times;</span>
            </div>
            <div class="modal-body">
                <div class="auth-tabs">
                    <button class="auth-tab-btn active" data-auth-form="login">Login</button>
                    <button class="auth-tab-btn" data-auth-form="register">Register</button>
                </div>
                <form id="loginForm" class="auth-form active-form">
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="loginEmail" placeholder="Email address" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="loginPassword" placeholder="Password" required>
                    </div>
                    <button type="submit" class="btn-primary full-width">Login</button>
                    <div class="form-message" id="loginMessage"></div>
                </form>
                <form id="registerForm" class="auth-form">
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" id="regName" placeholder="Full name" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="regEmail" placeholder="Email address" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="regPassword" placeholder="Password (min. 6 characters)" required>
                    </div>
                    <button type="submit" class="btn-primary full-width">Register</button>
                    <div class="form-message" id="registerMessage"></div>
                </form>
            </div>
        </div>
    </div>

    
    <div id="paymentModal" class="modal" style="display:none;">
        <div class="modal-content" style="max-width:460px;">
            <div class="modal-header">
                <h3><i class="fas fa-mobile-alt"></i> M-Pesa Payment</h3>
                <span class="close-payment-modal">&times;</span>
            </div>
            <div class="modal-body">

                
                <div id="payStep1">
                    <div class="payment-slot-info" id="paySlotInfo"></div>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" id="payPhone" placeholder="M-Pesa number e.g. 0712345678" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-clock"></i>
                        <select id="payDuration">
                            <option value="1">1 hour</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-car"></i>
                        <input type="text" id="payPlate" placeholder="Number plate e.g. KAA 123B" required style="text-transform:uppercase;">
                    </div>
                    <div class="form-message" id="payStep1Message"></div>
                    <div class="modal-actions" style="margin-top:12px;">
                        <button id="payInitiateBtn" class="btn-primary full-width"><i class="fas fa-paper-plane"></i> Send STK Push</button>
                        <button id="payCancelStep1Btn" class="btn-secondary full-width" style="margin-top:8px;">Cancel</button>
                    </div>
                </div>

                
                <div id="payStep2" style="display:none;">
                    <div class="stk-waiting">
                        <div class="stk-phone-icon"><i class="fas fa-mobile-alt"></i></div>
                        <h4>Check Your Phone</h4>
                        <p id="payWaitingText"></p>
                        <p class="stk-sub">Enter your <strong>M-Pesa PIN</strong> on your phone to complete payment.</p>
                        <div class="stk-timer"><i class="fas fa-clock"></i> Expires in <span id="stkCountdown">60</span>s</div>
                        <div class="stk-deny-notice"><i class="fas fa-exclamation-triangle"></i> Slot will <strong>NOT</strong> be reserved until payment is confirmed.</div>
                    </div>
                    <div class="form-message" id="payStep2Message"></div>
                    <div class="modal-actions" style="margin-top:16px;">
                        <button id="payConfirmBtn" class="btn-primary full-width"><i class="fas fa-check-circle"></i> I Have Entered My PIN</button>
                        <button id="payDeclineBtn" class="btn-secondary full-width" style="margin-top:8px;"><i class="fas fa-times-circle"></i> Cancel — I Did Not Pay</button>
                    </div>
                </div>

                <!-- Step 3: Success receipt -->
                <div id="payStep3" style="display:none;">
                    <div class="payment-success">
                        <div class="success-icon"><i class="fas fa-check-circle"></i></div>
                        <h4>Payment Confirmed!</h4>
                        <p>Your parking slot has been reserved successfully.</p>
                        <div class="receipt-box" id="payReceiptBox"></div>
                    </div>
                    <button id="payDoneBtn" class="btn-primary full-width" style="margin-top:16px;"><i class="fas fa-parking"></i> View My Reservation</button>
                </div>

            </div>
        </div>
    </div>

    
    <div id="confirmModal" class="modal mini-modal" style="display:none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Reserve This Spot?</h3>
                <span class="close-confirm-modal">&times;</span>
            </div>
            <div class="modal-body">
                <p id="confirmSlotInfo"></p>
                <p class="payment-notice"><i class="fas fa-info-circle"></i> Payment via M-Pesa is required to confirm your reservation.</p>
                <div class="modal-actions">
                    <button id="confirmReserveBtn" class="btn-primary"><i class="fas fa-mobile-alt"></i> Proceed to Payment</button>
                    <button id="cancelConfirmBtn" class="btn-secondary">Cancel</button>
                </div>
            </div>
        </div>
    </div>

    
    <div id="addSpotModal" class="modal" style="display: none;">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h3>Add New Parking Spot</h3>
                <span class="close-add-modal">&times;</span>
            </div>
            <div class="modal-body">
                <form id="addSpotForm">
                    <div class="input-group">
                        <i class="fas fa-hashtag"></i>
                        <input type="text" id="slotNumber" placeholder="Slot Number (e.g., P-401)" required>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-map-marker-alt"></i>
                        <select id="slotZone" required>
                            <option value="A">Zone A</option>
                            <option value="B">Zone B</option>
                            <option value="C">Zone C</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <i class="fas fa-money-bill"></i>
                        <input type="number" id="slotPrice" step="10" placeholder="Price per hour (KES)" required>
                    </div>
                    <button type="submit" class="btn-primary full-width">Add Spot</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Profile Modal -->
    <div id="profileModal" class="modal" style="display:none;">
        <div class="modal-content" style="max-width:480px;">
            <div class="modal-header">
                <h3><i class="fas fa-user-circle"></i> My Profile</h3>
                <span class="close-profile-modal">&times;</span>
            </div>
            <div class="modal-body">
                <div style="margin-bottom:16px;">
                    <h4 style="margin-bottom:12px;">Personal Information</h4>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" id="profileName" placeholder="Full Name">
                    </div>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="profileEmail" placeholder="Email" disabled style="opacity:0.6;">
                    </div>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" id="profilePhone" placeholder="Phone number">
                    </div>
                    <button id="saveProfileBtn" class="btn-primary full-width" style="margin-top:8px;"><i class="fas fa-save"></i> Save Changes</button>
                </div>
                <hr style="margin:16px 0;border:none;border-top:1px solid #eee;">
                <div>
                    <h4 style="margin-bottom:12px;">Change Password</h4>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="currentPassword" placeholder="Current password">
                    </div>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="newPassword" placeholder="New password (min. 6 characters)">
                    </div>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="confirmPassword" placeholder="Confirm new password">
                    </div>
                    <button id="changePasswordBtn" class="btn-secondary full-width" style="margin-top:8px;"><i class="fas fa-key"></i> Change Password</button>
                </div>
            </div>
        </div>
    </div>

    <footer class="app-footer">
        <p>&copy; 2026 Park&Go. All rights reserved.</p>
    </footer>

    <script src="script.js"></script>
</body>
</html>