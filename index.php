<?php
session_start();

$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'vtown';

$puroks = ['Proper Left', 'Proper Right', 'Angel Village', 'Camarin', 'Dike', 'Tab-Angan'];
$residentStatuses = ['Single', 'Married', 'Widow', 'Separated'];

function clean_value($value): string
{
    $value = trim((string) $value);
    return preg_replace('/\s+/', ' ', $value);
}

function escape_value($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function is_valid_date_value($date): bool
{
    $dateObject = DateTime::createFromFormat('Y-m-d', $date);
    return $dateObject && $dateObject->format('Y-m-d') === $date;
}

function redirect_to_index(): void
{
    header('Location: index.php');
    exit;
}

$connection = @new mysqli($dbHost, $dbUser, $dbPass, $dbName);
$dbError = '';

if ($connection->connect_error) {
    $dbError = 'Database connection failed. Check your MySQL settings in index.php.';
} else {
    $connection->set_charset('utf8mb4');

    $connection->query("ALTER TABLE residents ADD COLUMN IF NOT EXISTS suffix VARCHAR(20) NOT NULL DEFAULT '' AFTER last_name");
    $connection->query("ALTER TABLE residents ADD COLUMN IF NOT EXISTS employment VARCHAR(150) NOT NULL DEFAULT '' AFTER birthdate");
    $connection->query("ALTER TABLE residents ADD COLUMN IF NOT EXISTS educational_attainment VARCHAR(100) NOT NULL DEFAULT '' AFTER employment");
    $connection->query("ALTER TABLE residents DROP COLUMN IF EXISTS age");
}

$loginError = '';
$formErrors = [];
$showModal = false;
$modalMode = 'add';

$formData = [
    'resident_id' => '',
    'last_name' => '',
    'suffix' => '',
    'first_name' => '',
    'middle_name' => '',
    'address' => '',
    'birthdate' => '',
    'employment' => '',
    'educational_attainment' => '',
    'contact' => '',
    'status' => ''
];

if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    if (!empty($_SESSION['admin_id']) && $dbError === '') {
        $logoutStatement = $connection->prepare('UPDATE admins SET status = ? WHERE id = ?');
        if ($logoutStatement) {
            $offlineStatus = 'Offline';
            $logoutStatement->bind_param('si', $offlineStatus, $_SESSION['admin_id']);
            $logoutStatement->execute();
            $logoutStatement->close();
        }
    }

    session_unset();
    session_destroy();
    redirect_to_index();
}

if (!empty($_SESSION['is_logged_in']) && isset($_GET['action']) && $_GET['action'] === 'get_resident' && $dbError === '') {
    header('Content-Type: application/json; charset=utf-8');

    $residentId = (int) ($_GET['id'] ?? 0);

    if ($residentId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid resident ID.']);
        exit;
    }

    $fetchStatement = $connection->prepare('SELECT id, last_name, suffix, first_name, middle_name, address, birthdate, employment, educational_attainment, contact_number, status FROM residents WHERE id = ? LIMIT 1');

    if (!$fetchStatement) {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
        exit;
    }

    $fetchStatement->bind_param('i', $residentId);
    $fetchStatement->execute();
    $fetchResult = $fetchStatement->get_result();
    $resident = $fetchResult ? $fetchResult->fetch_assoc() : null;
    $fetchStatement->close();

    if (!$resident) {
        echo json_encode(['success' => false, 'message' => 'Resident not found.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'resident' => [
            'id'                     => $resident['id'],
            'last_name'              => $resident['last_name'],
            'suffix'                 => $resident['suffix'],
            'first_name'             => $resident['first_name'],
            'middle_name'            => $resident['middle_name'],
            'address'                => $resident['address'],
            'birthdate'              => $resident['birthdate'],
            'employment'             => $resident['employment'],
            'educational_attainment' => $resident['educational_attainment'],
            'contact_number'         => $resident['contact_number'],
            'status'                 => $resident['status'],
        ]
    ]);
    exit;
}

if (!empty($_SESSION['is_logged_in']) && isset($_GET['export']) && $_GET['export'] === 'csv' && $dbError === '') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="barangay_residents.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Last Name', 'Suffix', 'First Name', 'Middle Name', 'Sitio', 'Birthdate', 'Employment', 'Educational Attainment', 'Contact Number', 'Status']);

    $exportQuery = $connection->query('SELECT last_name, suffix, first_name, middle_name, address, birthdate, employment, educational_attainment, contact_number, status FROM residents ORDER BY id DESC');
    if ($exportQuery) {
        while ($row = $exportQuery->fetch_assoc()) {
            fputcsv($output, [
                $row['last_name'],
                $row['suffix'],
                $row['first_name'],
                $row['middle_name'],
                $row['address'],
                $row['birthdate'],
                $row['employment'],
                $row['educational_attainment'],
                $row['contact_number'],
                $row['status']
            ]);
        }
        $exportQuery->free();
    }

    fclose($output);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $loginId = clean_value($_POST['login_id'] ?? '');
        $password = clean_value($_POST['password'] ?? '');

        if ($dbError !== '') {
            $loginError = $dbError;
        } elseif ($loginId === '' || $password === '') {
            $loginError = 'Please enter your username and password.';
        } else {
            $statement = $connection->prepare('SELECT id, username, password, full_name FROM admins WHERE username = ? LIMIT 1');
            if ($statement) {
                $statement->bind_param('s', $loginId);
                $statement->execute();
                $result = $statement->get_result();
                $admin = $result ? $result->fetch_assoc() : null;
                $statement->close();

                $passwordMatches = false;
                if ($admin) {
                    $passwordMatches = $password === $admin['password'] || password_verify($password, $admin['password']);
                }

                if ($admin && $passwordMatches) {
                    $_SESSION['is_logged_in'] = true;
                    $_SESSION['admin_id'] = (int) $admin['id'];
                    $_SESSION['admin_full_name'] = $admin['full_name'];

                    $onlineStatement = $connection->prepare('UPDATE admins SET status = ? WHERE id = ?');
                    if ($onlineStatement) {
                        $onlineStatus = 'Online';
                        $onlineStatement->bind_param('si', $onlineStatus, $admin['id']);
                        $onlineStatement->execute();
                        $onlineStatement->close();
                    }

                    redirect_to_index();
                } else {
                    $loginError = 'Invalid credentials. Use admin / admin123.';
                }
            } else {
                $loginError = 'Unable to process login right now.';
            }
        }
    }

    if (!empty($_SESSION['is_logged_in']) && $dbError === '') {
        if ($action === 'save_resident') {
            $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

            $formData['resident_id'] = clean_value($_POST['resident_id'] ?? '');
            $formData['last_name'] = clean_value($_POST['last_name'] ?? '');
            $formData['suffix'] = clean_value($_POST['suffix'] ?? '');
            $formData['first_name'] = clean_value($_POST['first_name'] ?? '');
            $formData['middle_name'] = clean_value($_POST['middle_name'] ?? '');
            $formData['address'] = clean_value($_POST['address'] ?? '');
            $formData['birthdate'] = clean_value($_POST['birthdate'] ?? '');
            $formData['employment'] = clean_value($_POST['employment'] ?? '');
            $formData['educational_attainment'] = clean_value($_POST['educational_attainment'] ?? '');
            $formData['contact'] = clean_value($_POST['contact'] ?? '');
            $formData['status'] = clean_value($_POST['status'] ?? '');

            if ($formData['last_name'] === '') {
                $formErrors[] = 'Last Name is required.';
            }

            if ($formData['first_name'] === '') {
                $formErrors[] = 'First Name is required.';
            }

            if ($formData['middle_name'] === '') {
                $formErrors[] = 'Middle Name is required.';
            }

            if ($formData['address'] === '' || !in_array($formData['address'], $puroks, true)) {
                $formErrors[] = 'Please select a valid Sitio.';
            }

            if ($formData['birthdate'] === '' || !is_valid_date_value($formData['birthdate'])) {
                $formErrors[] = 'Please enter a valid Birthdate.';
            }

            if ($formData['contact'] !== '' && !preg_match('/^\d{11}$/', $formData['contact'])) {
                $formErrors[] = 'Contact Number must be exactly 11 digits.';
            }

            if ($formData['status'] === '' || !in_array($formData['status'], $residentStatuses, true)) {
                $formErrors[] = 'Please select a valid Status.';
            }

            if (!empty($formErrors)) {
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['success' => false, 'errors' => $formErrors]);
                    exit;
                }
                $showModal = true;
                $modalMode = $formData['resident_id'] !== '' ? 'edit' : 'add';
            } else {
                $isEdit = $formData['resident_id'] !== '';
                $savedResidentId = 0;

                if ($isEdit) {
                    $updateStatement = $connection->prepare('UPDATE residents SET last_name = ?, suffix = ?, first_name = ?, middle_name = ?, address = ?, birthdate = ?, employment = ?, educational_attainment = ?, contact_number = ?, status = ? WHERE id = ?');
                    if ($updateStatement) {
                        $residentId = (int) $formData['resident_id'];
                        $updateStatement->bind_param(
                            'ssssssssssi',
                            $formData['last_name'],
                            $formData['suffix'],
                            $formData['first_name'],
                            $formData['middle_name'],
                            $formData['address'],
                            $formData['birthdate'],
                            $formData['employment'],
                            $formData['educational_attainment'],
                            $formData['contact'],
                            $formData['status'],
                            $residentId
                        );
                        $updateStatement->execute();
                        $updateStatement->close();
                        $savedResidentId = $residentId;
                    }
                } else {
                    $insertStatement = $connection->prepare('INSERT INTO residents (last_name, suffix, first_name, middle_name, address, birthdate, employment, educational_attainment, contact_number, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    if ($insertStatement) {
                        $insertStatement->bind_param(
                            'ssssssssss',
                            $formData['last_name'],
                            $formData['suffix'],
                            $formData['first_name'],
                            $formData['middle_name'],
                            $formData['address'],
                            $formData['birthdate'],
                            $formData['employment'],
                            $formData['educational_attainment'],
                            $formData['contact'],
                            $formData['status']
                        );
                        $insertStatement->execute();
                        $savedResidentId = $connection->insert_id;
                        $insertStatement->close();
                    }
                }

                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success' => true,
                        'mode' => $isEdit ? 'edit' : 'add',
                        'resident' => [
                            'id'                     => $savedResidentId,
                            'last_name'              => $formData['last_name'],
                            'suffix'                 => $formData['suffix'],
                            'first_name'             => $formData['first_name'],
                            'middle_name'            => $formData['middle_name'],
                            'address'                => $formData['address'],
                            'birthdate'              => $formData['birthdate'],
                            'employment'             => $formData['employment'],
                            'educational_attainment' => $formData['educational_attainment'],
                            'contact_number'         => $formData['contact'],
                            'status'                 => $formData['status'],
                        ]
                    ]);
                    exit;
                }

                redirect_to_index();
            }
        }

        if ($action === 'delete_resident') {
            $residentId = (int) ($_POST['resident_id'] ?? 0);

            if ($residentId > 0) {
                $deleteStatement = $connection->prepare('DELETE FROM residents WHERE id = ?');
                if ($deleteStatement) {
                    $deleteStatement->bind_param('i', $residentId);
                    $deleteStatement->execute();
                    $deleteStatement->close();
                }
            }

            redirect_to_index();
        }
    }
}

$residents = [];
$totalResidents = 0;
$purokCount = count($puroks);

if (!empty($_SESSION['is_logged_in']) && $dbError === '') {
    $residentQuery = $connection->query('SELECT id, last_name, suffix, first_name, middle_name, address, birthdate, employment, educational_attainment, contact_number, status FROM residents ORDER BY id DESC');
    if ($residentQuery) {
        while ($row = $residentQuery->fetch_assoc()) {
            $residents[] = $row;
        }
        $residentQuery->free();
    }

    $totalResidents = count($residents);
}

$adminDisplayName = $_SESSION['admin_full_name'] ?? 'Admin User';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Poblacion 5 Information System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="<?php echo !empty($_SESSION['is_logged_in']) ? 'dashboard-body' : 'login-body'; ?> <?php echo $showModal ? 'modal-open' : ''; ?>">

<?php if (empty($_SESSION['is_logged_in'])): ?>
    <main class="login-page">
        <section class="login-card">
            <div class="login-logo-wrap">
                <div class="login-logo-shell">
                    <div class="login-logo-box">
                        <img src="images/hamticlogo.jpg" alt="Municipality Logo">
                    </div>
                </div>
            </div>

            <h1 class="login-title">Poblacion 5 Hamtic, Antique</h1>
            

            <?php if ($loginError !== ''): ?>
                <div class="login-message"><?php echo escape_value($loginError); ?></div>
            <?php endif; ?>

            <form method="POST" class="login-form" id="loginForm">
                <input type="hidden" name="action" value="login">

                <div class="login-group">
                    <label for="login_id">Email Address</label>
                    <div class="login-input-wrap">
                        <span class="left-icon"><i class="fa-solid fa-envelope"></i></span>
                        <input type="text" id="login_id" name="login_id" autocomplete="username" required>
                    </div>
                </div>

                <div class="login-group">
                    <label for="password">Password</label>
                    <div class="login-input-wrap password-wrap">
                        <span class="left-icon"><i class="fa-solid fa-lock"></i></span>
                        <input type="password" id="password" name="password" autocomplete="current-password" required>
                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Toggle password visibility">
                            <i class="fa-solid fa-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="signin-btn">
                    <i class="fa-solid fa-right-to-bracket"></i>
                    <span>Sign In</span>
                </button>
            </form>

            <div class="login-divider"></div>
            <p class="login-credentials">Default credentials: admin / admin123</p>
        </section>
    </main>
<?php else: ?>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand-area">
                <div class="brand-logo">
                    <img src="images/hamticlogo.jpg" alt="Municipality Logo">
                </div>

                <div class="brand-text">
                    <h1>Poblacion 5 Hamtic, Antique </h1>
                    <p>Information System</p>
                </div>
            </div>

            <div class="topbar-user">
                <div class="user-info">
                    <div class="user-name"><?php echo escape_value($adminDisplayName); ?></div>
                    <div class="user-status">
                        <span class="status-dot"></span>
                        <span>Online</span>
                    </div>
                </div>

                <a href="index.php?logout=1" class="logout-btn" id="logoutBtn">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </header>

    <main class="dashboard-container">
        <?php if ($dbError !== ''): ?>
            <div class="dashboard-error"><?php echo escape_value($dbError); ?></div>
        <?php endif; ?>

        <section class="stats-grid">
            <article class="stat-card">
                <div class="stat-icon blue">
                    <i class="fa-solid fa-users"></i>
                </div>
                <div class="stat-details">
                    <div class="stat-label">TOTAL RESIDENTS</div>
                    <div class="stat-value" id="totalResidentsStat"><?php echo $totalResidents; ?></div>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-icon green">
                    <i class="fa-solid fa-map-location-dot"></i>
                </div>
                <div class="stat-details">
                    <div class="stat-label">SITIOS</div>
                    <div class="stat-value"><?php echo $purokCount; ?></div>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-icon orange">
                    <i class="fa-solid fa-filter"></i>
                </div>
                <div class="stat-details">
                    <div class="stat-label">FILTERED RESULTS</div>
                    <div class="stat-value" id="filteredResultsStat"><?php echo $totalResidents; ?></div>
                </div>
            </article>

            <article class="stat-card">
                <div class="stat-icon purple">
                    <i class="fa-solid fa-file-lines"></i>
                </div>
                <div class="stat-details">
                    <div class="stat-label">CURRENT PAGE</div>
                    <div class="stat-value" id="currentPageStat">1</div>
                </div>
            </article>
        </section>

        <section class="manage-card">
            <div class="manage-top">
                <div class="manage-title">
                    <i class="fa-solid fa-users-gear"></i>
                    <h2>Manage Residents</h2>
                </div>

                <div class="header-buttons">
                    <button type="button" class="header-btn add-resident-btn" id="openAddResident">
                        <i class="fa-solid fa-user-plus"></i>
                        <span>Add Resident</span>
                    </button>

                    <a href="index.php?export=csv" class="header-btn export-btn">
                        <i class="fa-solid fa-file-arrow-down"></i>
                        <span>Export CSV</span>
                    </a>
                </div>
            </div>

            <div class="controls-row">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="searchInput" placeholder="Search by full name, address, or birthdate">
                </div>

                <div class="right-controls">
                    <select id="purokFilter">
                        <option value="All Sitios">All Sitios</option>
                        <?php foreach ($puroks as $purok): ?>
                            <option value="<?php echo escape_value($purok); ?>"><?php echo escape_value($purok); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select id="perPageSelect">
                        <option value="10" selected>10 per page</option>
                        <option value="25">25 per page</option>
                        <option value="50">50 per page</option>
                    </select>
                </div>
            </div>

            <div class="table-area">
                <table class="residents-table">
                    <thead>
                        <tr>
                            <th>FULL NAME <i class="fa-solid fa-sort"></i></th>
                            <th>SITIO <i class="fa-solid fa-sort"></i></th>
                            <th>BIRTHDATE <i class="fa-solid fa-sort"></i></th>
                            <th>EMPLOYMENT <i class="fa-solid fa-sort"></i></th>
                            <th>EDUCATIONAL ATTAINMENT <i class="fa-solid fa-sort"></i></th>
                            <th>CONTACT</th>
                            <th>STATUS</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody id="residentTableBody">
                        <?php foreach ($residents as $resident): ?>
                            <?php
                                $fullNameOne = strtolower(trim($resident['first_name'] . ' ' . $resident['middle_name'] . ' ' . $resident['last_name']));
                                $fullNameTwo = strtolower(trim($resident['last_name'] . ' ' . $resident['first_name'] . ' ' . $resident['middle_name']));
                                $searchBlob = strtolower(trim($fullNameOne . ' ' . $fullNameTwo . ' ' . $resident['address'] . ' ' . $resident['birthdate'] . ' ' . $resident['status']));
                            ?>
                            <tr
                                class="resident-row"
                                data-id="<?php echo escape_value($resident['id']); ?>"
                                data-search="<?php echo escape_value($searchBlob); ?>"
                                data-purok="<?php echo escape_value($resident['address']); ?>"
                                data-last-name="<?php echo escape_value($resident['last_name']); ?>"
                                data-suffix="<?php echo escape_value($resident['suffix']); ?>"
                                data-first-name="<?php echo escape_value($resident['first_name']); ?>"
                                data-middle-name="<?php echo escape_value($resident['middle_name']); ?>"
                                data-address="<?php echo escape_value($resident['address']); ?>"
                                data-birthdate="<?php echo escape_value($resident['birthdate']); ?>"
                                data-employment="<?php echo escape_value($resident['employment']); ?>"
                                data-education="<?php echo escape_value($resident['educational_attainment']); ?>"
                                data-contact="<?php echo escape_value($resident['contact_number']); ?>"
                                data-status="<?php echo escape_value($resident['status']); ?>"
                            >
                                <?php
                                    $displaySuffix = $resident['suffix'] !== '' ? ' ' . $resident['suffix'] : '';
                                    $fullName = $resident['last_name'] . $displaySuffix . ', ' . $resident['first_name'] . ' ' . $resident['middle_name'];
                                ?>
                                <td><?php echo escape_value($fullName); ?></td>
                                <td><?php echo escape_value($resident['address']); ?></td>
                                <td><?php echo escape_value($resident['birthdate']); ?></td>
                                <td><?php echo escape_value($resident['employment'] !== '' ? $resident['employment'] : '—'); ?></td>
                                <td><?php echo escape_value($resident['educational_attainment'] !== '' ? $resident['educational_attainment'] : '—'); ?></td>
                                <td><?php echo escape_value($resident['contact_number'] !== '' ? $resident['contact_number'] : '—'); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $resident['status'])); ?>">
                                        <?php echo escape_value($resident['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button type="button" class="mini-action edit-action editResidentBtn" title="Edit">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>

                                        <form method="POST" class="delete-form">
                                            <input type="hidden" name="action" value="delete_resident">
                                            <input type="hidden" name="resident_id" value="<?php echo escape_value($resident['id']); ?>">
                                            <button type="submit" class="mini-action delete-action" title="Delete">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="empty-state" id="emptyState">
                    <div class="empty-state-icon">
                        <i class="fa-solid fa-user-slash"></i>
                    </div>
                    <h3>No residents found</h3>
                    <p>Click "Add Resident" to get started</p>
                </div>
            </div>

            <div class="table-footer">
                <div class="table-footer-text" id="tableInfo">Showing 0 to 0 of 0 residents</div>

                <div class="pagination-buttons">
                    <button type="button" class="page-btn" id="firstPageBtn">
                        <i class="fa-solid fa-backward-step"></i> First
                    </button>
                    <button type="button" class="page-btn" id="prevPageBtn">
                        <i class="fa-solid fa-chevron-left"></i> Prev
                    </button>
                    <button type="button" class="page-btn" id="nextPageBtn">
                        Next <i class="fa-solid fa-chevron-right"></i>
                    </button>
                    <button type="button" class="page-btn" id="lastPageBtn">
                        Last <i class="fa-solid fa-forward-step"></i>
                    </button>
                </div>
            </div>
        </section>
    </main>

    <div class="modal-backdrop <?php echo $showModal ? 'show' : ''; ?>" id="modalBackdrop"></div>

    <section class="resident-modal <?php echo $showModal ? 'show' : ''; ?>" id="residentModal">
        <div class="modal-header">
            <div class="modal-title-area">
                <i class="fa-solid <?php echo $modalMode === 'edit' ? 'fa-user-pen' : 'fa-user-plus'; ?>" id="modalTitleIcon"></i>
                <h2 id="modalTitle"><?php echo $modalMode === 'edit' ? 'Edit Resident' : 'Add New Resident'; ?></h2>
            </div>

            <button type="button" class="modal-close-btn" id="closeModalBtn">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="modal-line"></div>

        <?php if (!empty($formErrors)): ?>
            <div class="form-error-box">
                <?php foreach ($formErrors as $error): ?>
                    <div><?php echo escape_value($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" id="residentForm">
            <div id="formErrorBox" class="form-error-box" style="display:none;"></div>
            <input type="hidden" name="action" value="save_resident">
            <input type="hidden" name="resident_id" id="resident_id" value="<?php echo escape_value($formData['resident_id']); ?>">

            <div class="modal-form-group">
                <label for="last_name">Last Name <span>*</span></label>
                <input type="text" name="last_name" id="last_name" value="<?php echo escape_value($formData['last_name']); ?>" required>
            </div>

            <div class="modal-form-group">
                <label for="suffix">Suffix</label>
                <select name="suffix" id="suffix">
                    <option value="">None</option>
                    <option value="Jr." <?php echo $formData['suffix'] === 'Jr.' ? 'selected' : ''; ?>>Jr.</option>
                    <option value="Sr." <?php echo $formData['suffix'] === 'Sr.' ? 'selected' : ''; ?>>Sr.</option>
                    <option value="II" <?php echo $formData['suffix'] === 'II' ? 'selected' : ''; ?>>II</option>
                    <option value="III" <?php echo $formData['suffix'] === 'III' ? 'selected' : ''; ?>>III</option>
                    <option value="IV" <?php echo $formData['suffix'] === 'IV' ? 'selected' : ''; ?>>IV</option>
                    <option value="V" <?php echo $formData['suffix'] === 'V' ? 'selected' : ''; ?>>V</option>
                </select>
            </div>

            <div class="modal-form-group">
                <label for="first_name">First Name <span>*</span></label>
                <input type="text" name="first_name" id="first_name" value="<?php echo escape_value($formData['first_name']); ?>" required>
            </div>

            <div class="modal-form-group">
                <label for="middle_name">Middle Name <span>*</span></label>
                <input type="text" name="middle_name" id="middle_name" value="<?php echo escape_value($formData['middle_name']); ?>" required>
            </div>

            <div class="modal-form-group">
                <label for="address">Sitio <span>*</span></label>
                <select name="address" id="address" required>
                    <option value="">Select Sitio</option>
                    <?php foreach ($puroks as $purok): ?>
                        <option value="<?php echo escape_value($purok); ?>" <?php echo $formData['address'] === $purok ? 'selected' : ''; ?>>
                            <?php echo escape_value($purok); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="modal-form-group">
                <label for="birthdate">Birthdate <span>*</span></label>
                <input type="date" name="birthdate" id="birthdate" value="<?php echo escape_value($formData['birthdate']); ?>" required>
            </div>

            <div class="modal-form-group">
                <label for="employment">Employment / Occupation</label>
                <input type="text" name="employment" id="employment" placeholder="e.g. Teacher, Farmer, OFW" value="<?php echo escape_value($formData['employment']); ?>">
            </div>

            <div class="modal-form-group">
                <label for="educational_attainment">Educational Attainment</label>
                <select name="educational_attainment" id="educational_attainment">
                    <option value="">Select Attainment</option>
                    <?php
                    $educationLevels = [
                        'No Formal Education',
                        'Elementary Level',
                        'Elementary Graduate',
                        'High School Level',
                        'High School Graduate',
                        'Senior High School Graduate',
                        'Vocational / Technical Course',
                        'College Level',
                        'College Graduate',
                        'Post Graduate (Masters)',
                        'Post Graduate (Doctorate)',
                    ];
                    foreach ($educationLevels as $level):
                    ?>
                        <option value="<?php echo escape_value($level); ?>" <?php echo $formData['educational_attainment'] === $level ? 'selected' : ''; ?>>
                            <?php echo escape_value($level); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="modal-form-group">
                <label for="contact">Contact Number</label>
                <input
                    type="text"
                    name="contact"
                    id="contact"
                    inputmode="numeric"
                    maxlength="11"
                    pattern="[0-9]{11}"
                    value="<?php echo escape_value($formData['contact']); ?>"
                >
            </div>

            <div class="modal-form-group">
                <label for="status">Status <span>*</span></label>
                <select name="status" id="status" required>
                    <option value="">Select Status</option>
                    <?php foreach ($residentStatuses as $residentStatus): ?>
                        <option value="<?php echo escape_value($residentStatus); ?>" <?php echo $formData['status'] === $residentStatus ? 'selected' : ''; ?>>
                            <?php echo escape_value($residentStatus); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="modal-footer-line"></div>

            <div class="modal-actions">
                <button type="button" class="modal-btn cancel-btn" id="cancelModalBtn">
                    <i class="fa-solid fa-xmark"></i>
                    <span>Cancel</span>
                </button>

                <button type="submit" class="modal-btn save-btn">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save</span>
                </button>
            </div>
        </form>
    </section>
<?php endif; ?>

<script src="javascrpt/script.js"></script>
</body>
</html>