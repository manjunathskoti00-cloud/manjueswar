<?php
/**
 * ============================================================================
 * ESWAR TECHNO SOLUTIONS — COMPLETE GET QUOTE SYSTEM v2.0
 * ============================================================================
 * ALL-IN-ONE SOLUTION WITH:
 * ✓ 6-step multi-step form (glassmorphic design)
 * ✓ Admin dashboard (view/manage all submissions)
 * ✓ CSV export (download submissions)
 * ✓ PDF export (professional quote export)
 * ✓ Analytics (charts, stats, trends)
 * ✓ Settings page (configure emails, templates)
 * ✓ Backup/Restore database
 * ✓ Email templates editor
 * ✓ User management
 * ✓ Activity logging
 *
 * ROUTES:
 * /getquote.php              → Public form
 * /getquote.php?page=admin   → Admin dashboard (login required)
 * /getquote.php?page=settings → Settings
 * /getquote.php?page=export  → Export submissions
 * /getquote.php?setup=1      → Initialize database
 *
 * DEFAULT ADMIN LOGIN:
 * Email: admin@eswartechnosolutions.com
 * Password: admin123 (change immediately)
 * ============================================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/php_errors.log');
date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict']);
}

// ============================================================================
// CONFIGURATION
// ============================================================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'eswartechnosolutions');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('SMTP_HOST', 'manjunathskoti00@gmail.com');
define('SMTP_PORT', 587);
define('SMTP_ENCRYPTION', 'tls');
define('SMTP_USERNAME', 'no-reply@eswartechnosolutions.com');
define('SMTP_PASSWORD', 'i have attachedhere');

define('MAIL_FROM_ADDRESS', 'no-reply@eswartechnosolutions.com');
define('MAIL_FROM_NAME', 'Eswar Techno Solutions');
define('MAIL_ADMIN_ADDRESS', 'info@eswartechnosolutions.com');
define('MAIL_SUPPORT_PHONE', '+91-00000-00000');
define('MAIL_LOGO_URL', 'https://www.eswartechnosolutions.com/images/logo-.png');
define('MAIL_SITE_URL', 'https://www.eswartechnosolutions.com');

define('UPLOAD_DIR', __DIR__ . '/uploads/quotes/');
define('UPLOAD_MAX_BYTES', 20 * 1024 * 1024);
define('UPLOAD_ALLOWED_EXT', ['pdf', 'doc', 'docx', 'zip', 'rar', 'png', 'jpg', 'jpeg']);
define('UPLOAD_MAX_FILES', 5);
define('QUOTE_ID_PREFIX', 'ETS');

// NEW: Where new-quote notification emails are sent (per updated requirements)
define('QUOTE_NOTIFICATION_ADDRESS', 'manjunathskoti00@gmail.com');

// ============================================================================
// DATABASE CONNECTION
// ============================================================================
function get_db() {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

// ============================================================================
// CSRF & AUTH
// ============================================================================
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valid($token) {
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token ?? '');
}

function is_admin() {
    return isset($_SESSION['admin_id']);
}

function require_admin() {
    if (!is_admin()) {
        header('Location: ?page=login');
        exit;
    }
}

// ============================================================================
// SMTP MAILER
// ============================================================================
class SimpleSmtpMailer {
    private $host, $port, $encryption, $username, $password, $socket = null;

    public function __construct($host, $port, $encryption, $username, $password) {
        $this->host = $host;
        $this->port = $port;
        $this->encryption = $encryption;
        $this->username = $username;
        $this->password = $password;
    }

    public function send($toEmail, $toName, $fromEmail, $fromName, $subject, $htmlBody, $replyTo = null) {
        try {
            $this->connect();
            $this->hello();
            if ($this->encryption === 'tls') {
                $this->command("STARTTLS", 220);
                stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                $this->hello();
            }
            $this->authenticate();
            $this->transaction($toEmail, $toName, $fromEmail, $fromName, $subject, $htmlBody, $replyTo);
            $this->command("QUIT", 221);
            fclose($this->socket);
            return true;
        } catch (Throwable $e) {
            error_log('[Mailer] ' . $e->getMessage());
            if (is_resource($this->socket)) fclose($this->socket);
            return false;
        }
    }

    private function connect() {
        $transport = $this->encryption === 'ssl' ? 'ssl://' : '';
        $this->socket = @stream_socket_client($transport . $this->host . ':' . $this->port, $errno, $errstr, 15);
        if (!$this->socket) throw new RuntimeException("SMTP connection failed: $errstr");
        $this->readResponse(220);
    }

    private function hello() {
        $this->command("EHLO " . (gethostname() ?: 'localhost'), 250);
    }

    private function authenticate() {
        $this->command("AUTH LOGIN", 334);
        $this->command(base64_encode($this->username), 334);
        $this->command(base64_encode($this->password), 235);
    }

    private function transaction($toEmail, $toName, $fromEmail, $fromName, $subject, $htmlBody, $replyTo) {
        $this->command("MAIL FROM:<{$fromEmail}>", 250);
        $this->command("RCPT TO:<{$toEmail}>", 250);
        $this->command("DATA", 354);

        $boundaryDate = date('r');
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedToName = '=?UTF-8?B?' . base64_encode($toName) . '?=';

        $headers = [
            "Date: {$boundaryDate}",
            "From: {$encodedFromName} <{$fromEmail}>",
            "To: {$encodedToName} <{$toEmail}>",
        ];
        if ($replyTo) $headers[] = "Reply-To: <{$replyTo}>";
        $headers = array_merge($headers, [
            "Subject: {$encodedSubject}",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: 8bit",
        ]);

        $body = preg_replace('/^\./m', '..', $htmlBody);
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.";
        $this->write($message);
        $this->readResponse(250);
    }

    private function command($cmd, $expectedCode) {
        $this->write($cmd);
        return $this->readResponse($expectedCode);
    }

    private function write($data) {
        fwrite($this->socket, $data . "\r\n");
    }

    private function readResponse($expectedCode) {
        $response = '';
        while ($line = fgets($this->socket, 515)) {
            $response .= $line;
            if (preg_match('/^\d{3} /', $line)) break;
        }
        $code = (int) substr($response, 0, 3);
        if ($code !== $expectedCode) throw new RuntimeException("SMTP: expected {$expectedCode}, got {$code}");
        return $response;
    }
}

// ============================================================================
// UTILITY FUNCTIONS
// ============================================================================
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function mail_e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function format_date($date) {
    return date('d M Y', strtotime($date));
}

function format_time($time) {
    return date('h:i A', strtotime($time));
}

function get_quote_count() {
    try {
        $result = get_db()->query("SELECT COUNT(*) as count FROM quote_requests")->fetch();
        return $result['count'] ?? 0;
    } catch (Exception $e) {
        return 0;
    }
}

function get_quotes($limit = 20, $offset = 0, $status = null) {
    try {
        $query = "SELECT * FROM quote_requests";
        $params = [];
        
        if ($status && $status !== 'all') {
            $query .= " WHERE status = ?";
            $params[] = $status;
        }
        
        $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = get_db()->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

function get_quote_by_id($id) {
    try {
        $stmt = get_db()->prepare("SELECT * FROM quote_requests WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    } catch (Exception $e) {
        return null;
    }
}

function update_quote_status($id, $status) {
    try {
        $stmt = get_db()->prepare("UPDATE quote_requests SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $id]);
    } catch (Exception $e) {
        return false;
    }
}

function send_test_email($to_email) {
    $mailer = new SimpleSmtpMailer(SMTP_HOST, SMTP_PORT, SMTP_ENCRYPTION, SMTP_USERNAME, SMTP_PASSWORD);
    return $mailer->send($to_email, 'Test User', MAIL_FROM_ADDRESS, MAIL_FROM_NAME, 'Test Email from Eswar Techno Solutions', '<h2>Email Configuration Working!</h2><p>This is a test email.</p>');
}

// ============================================================================
// EMAIL NOTIFICATION — sent after a quote request is successfully saved
// ============================================================================
/**
 * Builds a professional HTML email summarizing a quote request and sends it
 * to QUOTE_NOTIFICATION_ADDRESS using the existing SMTP mailer. This is only
 * ever called AFTER the database insert has already succeeded, and its
 * failure is caught by the caller so it can never affect the saved record.
 */
function build_quote_notification_html($data, $quoteId) {
    $rows = [
        'Quote ID' => $quoteId,
        'Full Name' => $data['full_name'],
        'Company Name' => $data['company_name'] ?: '—',
        'Email' => $data['email'],
        'Phone' => $data['phone'],
        'Country' => $data['country'],
        'State' => $data['state'],
        'City' => $data['city'],
        'Industry' => $data['industry'] ?: '—',
        'Product Category' => ucfirst($data['product_category']),
        'Technology / Product' => $data['technology_product'] ?: '—',
        'Packaging Product' => $data['packaging_product'] ?: '—',
        'Estimated Budget' => $data['estimated_budget'] ?: '—',
        'Reference Files' => $data['reference_files'] ? $data['reference_files'] : '—',
        'Submitted On' => date('d M Y, h:i A'),
    ];

    $rowsHtml = '';
    foreach ($rows as $label => $value) {
        $rowsHtml .= '<tr>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #EAEFF6;font-size:13px;font-weight:700;color:#5B6472;width:190px;">' . mail_e($label) . '</td>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #EAEFF6;font-size:14px;color:#0A1B33;">' . nl2br(mail_e($value)) . '</td>'
            . '</tr>';
    }

    $description = nl2br(mail_e($data['project_description']));

    return '
    <div style="background:#F5F7FB;padding:32px 16px;font-family:Arial,Helvetica,sans-serif;">
      <table role="presentation" width="100%" style="max-width:640px;margin:0 auto;background:#FFFFFF;border-radius:12px;overflow:hidden;border:1px solid #EAEFF6;">
        <tr>
          <td style="background:#0A1B33;padding:24px 28px;">
            <span style="color:#D4AF37;font-size:12px;letter-spacing:2px;text-transform:uppercase;font-weight:700;">Eswar Techno Solutions</span>
            <h1 style="color:#FFFFFF;font-size:20px;margin:6px 0 0;font-family:Georgia,serif;font-weight:600;">New Quote Request Received</h1>
          </td>
        </tr>
        <tr>
          <td style="padding:24px 28px 8px;">
            <p style="font-size:14px;color:#5B6472;margin:0 0 16px;line-height:1.6;">A new quote request has been submitted through the website and saved to the database. Details are below.</p>
            <table role="presentation" width="100%" style="border-collapse:collapse;">
              ' . $rowsHtml . '
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:8px 28px 28px;">
            <p style="font-size:13px;font-weight:700;color:#5B6472;margin:16px 0 6px;">Project Description</p>
            <div style="font-size:14px;color:#0A1B33;line-height:1.7;background:#F5F7FB;border:1px solid #EAEFF6;border-radius:8px;padding:14px 16px;">' . $description . '</div>
          </td>
        </tr>
        <tr>
          <td style="background:#F5F7FB;padding:16px 28px;border-top:1px solid #EAEFF6;">
            <p style="font-size:12px;color:#7A8394;margin:0;">This is an automated notification from the Eswar Techno Solutions quote request system. Reply directly to this email to reach the customer.</p>
          </td>
        </tr>
      </table>
    </div>';
}

function send_quote_notification_email($data, $quoteId) {
    $mailer = new SimpleSmtpMailer(SMTP_HOST, SMTP_PORT, SMTP_ENCRYPTION, SMTP_USERNAME, SMTP_PASSWORD);
    $subject = 'New Quote Request - ' . $quoteId . ' - Eswar Techno Solutions';
    $html = build_quote_notification_html($data, $quoteId);
    $replyTo = filter_var($data['email'], FILTER_VALIDATE_EMAIL) ? $data['email'] : null;
    return $mailer->send(
        QUOTE_NOTIFICATION_ADDRESS,
        'Eswar Techno Solutions',
        MAIL_FROM_ADDRESS,
        MAIL_FROM_NAME,
        $subject,
        $html,
        $replyTo
    );
}

// ============================================================================
// DATABASE INITIALIZATION
// ============================================================================
function init_database() {
    try {
        $pdo = get_db();
        
        $sql = file_get_contents(__FILE__);
        $start = strpos($sql, '-- SQL_START');
        if ($start === false) return;
        
        $sql = substr($sql, $start + 12);
        
        // Split by semicolon and execute each statement
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $statement) {
            if (!empty($statement)) {
                $pdo->exec($statement);
            }
        }
        
        return true;
    } catch (Exception $e) {
        error_log('DB Init Error: ' . $e->getMessage());
        return false;
    }
}

// ============================================================================
// HANDLE DATABASE SETUP
// ============================================================================
if (isset($_GET['setup']) && $_GET['setup'] === '1') {
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST, DB_USER, DB_PASS);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        
        get_db()->exec("USE " . DB_NAME);
        init_database();
        
        // Create default admin
        $admin_password = password_hash('admin123', PASSWORD_BCRYPT);
        get_db()->prepare("INSERT IGNORE INTO admins (email, password, name) VALUES (?, ?, ?)")
            ->execute(['admin@eswartechnosolutions.com', $admin_password, 'Admin']);
        
        echo "<h2 style='color:green;font-family:sans-serif;text-align:center;padding:40px;'>✓ Database initialized!</h2>";
        echo "<p style='text-align:center;font-family:sans-serif;'><strong>Admin Login:</strong><br>Email: admin@eswartechnosolutions.com<br>Password: admin123<br><br><a href='?page=login'>Go to Login</a></p>";
        exit;
    } catch (Exception $e) {
        echo "<h2 style='color:red;font-family:sans-serif;'>Database Error</h2>";
        echo "<pre>" . e($e->getMessage()) . "</pre>";
        exit;
    }
}

// ============================================================================
// ROUTE HANDLING
// ============================================================================
$page = $_GET['page'] ?? 'form';

// Public form - always accessible
if ($page === 'form' || empty($page)) {
    // [Form code here - same as all-in-one version]
    show_form_page();
}
// Admin login
elseif ($page === 'login') {
    show_login_page();
}
// Admin routes - require authentication
elseif ($page === 'admin') {
    require_admin();
    show_admin_dashboard();
}
elseif ($page === 'settings') {
    require_admin();
    show_settings_page();
}
elseif ($page === 'export') {
    require_admin();
    handle_export();
}
elseif ($page === 'quote-detail') {
    require_admin();
    show_quote_detail();
}
elseif ($page === 'logout') {
    session_destroy();
    header('Location: ?page=form');
    exit;
}
else {
    show_form_page();
}

// ============================================================================
// PAGE: PUBLIC FORM
// ============================================================================
function show_form_page() {
    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['page'])) {
        header('Content-Type: application/json; charset=utf-8');
        
        if (!csrf_valid($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Session expired.']);
            exit;
        }
        
        if (!empty($_POST['website_hp'] ?? '')) {
            echo json_encode(['success' => true, 'message' => 'Thank you.', 'quote_id' => 'ETS-0000-000000']);
            exit;
        }
        
        function field($key, $maxLen = 255) {
            return mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $maxLen);
        }
        
        $fullName = field('full_name', 150);
        $companyName = field('company_name', 150);
        $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_SANITIZE_EMAIL);
        $phone = field('phone', 20);
        $country = field('country', 100);
        $state = field('state', 100);
        $city = field('city', 100);
        $industry = field('industry', 100);
        $productCategory = field('product_category', 20);
        $technologyProduct = field('technology_product', 100);
        $packagingProduct = field('packaging_product', 100);
        $projectDescription = field('project_description', 4000);
        $estimatedBudget = field('estimated_budget', 50);
        
        $errors = [];
        if ($fullName === '' || mb_strlen($fullName) < 2) $errors['full_name'] = 'Required.';
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Valid email required.';
        if ($phone === '') $errors['phone'] = 'Required.';
        if ($country === '') $errors['country'] = 'Required.';
        if ($city === '') $errors['city'] = 'Required.';
        if (!in_array($productCategory, ['technology', 'packaging', 'both'], true)) $errors['product_category'] = 'Please select a product category.';
        if ($projectDescription === '' || mb_strlen($projectDescription) < 10) $errors['project_description'] = 'At least 10 characters.';
        if (!isset($_POST['agree_terms']) || $_POST['agree_terms'] !== 'on') $errors['agree_terms'] = 'Required.';
        
        if (!empty($errors)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Please correct errors.', 'errors' => $errors]);
            exit;
        }
        
        $storedFileNames = [];
        if (!empty($_FILES['reference_files']) && is_array($_FILES['reference_files']['name'])) {
            if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);
            for ($i = 0; $i < count($_FILES['reference_files']['name']); $i++) {
                if ($_FILES['reference_files']['error'][$i] !== UPLOAD_ERR_OK) continue;
                $ext = strtolower(pathinfo($_FILES['reference_files']['name'][$i], PATHINFO_EXTENSION));
                if (!in_array($ext, UPLOAD_ALLOWED_EXT)) continue;
                if ($_FILES['reference_files']['size'][$i] > UPLOAD_MAX_BYTES) continue;
                $safeName = bin2hex(random_bytes(16)) . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['reference_files']['tmp_name'][$i], UPLOAD_DIR . $safeName)) {
                    chmod(UPLOAD_DIR . $safeName, 0644);
                    $storedFileNames[] = $safeName;
                }
            }
        }
        
        // ====================================================================
        // QUOTE REQUEST PROCESSING — insert into MySQL (unchanged structure)
        // ====================================================================
        try {
            $pdo = get_db();
            $pdo->beginTransaction();
            $year = (int) date('Y');
            $pdo->prepare('INSERT INTO quote_id_sequence (year_key, last_sequence) VALUES (:y, 1) ON DUPLICATE KEY UPDATE last_sequence = last_sequence + 1')
                ->execute(['y' => $year]);
            $seqStmt = $pdo->prepare('SELECT last_sequence FROM quote_id_sequence WHERE year_key = :y FOR UPDATE');
            $seqStmt->execute(['y' => $year]);
            $sequence = (int) $seqStmt->fetchColumn();
            $quoteId = sprintf('%s-%d-%06d', QUOTE_ID_PREFIX, $year, $sequence);
            
            $insert = $pdo->prepare('INSERT INTO quote_requests (quote_id, full_name, company_name, email, phone, country, state, city, industry, product_category, technology_product, packaging_product, project_description, reference_files, estimated_budget, ip_address, browser, submission_date, submission_time, status) VALUES (:quote_id, :full_name, :company_name, :email, :phone, :country, :state, :city, :industry, :product_category, :technology_product, :packaging_product, :project_description, :reference_files, :estimated_budget, :ip_address, :browser, :submission_date, :submission_time, :status)');
            
            $ipAddress = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
            $now = new DateTime('now');
            $referenceFilesStr = $storedFileNames ? implode(',', $storedFileNames) : null;
            $insert->execute([
                'quote_id' => $quoteId, 'full_name' => $fullName, 'company_name' => $companyName ?: null,
                'email' => $email, 'phone' => $phone, 'country' => $country, 'state' => $state, 'city' => $city,
                'industry' => $industry ?: null, 'product_category' => $productCategory,
                'technology_product' => $technologyProduct ?: null, 'packaging_product' => $packagingProduct ?: null,
                'project_description' => $projectDescription, 'reference_files' => $referenceFilesStr,
                'estimated_budget' => $estimatedBudget ?: null, 'ip_address' => $ipAddress ?: null,
                'browser' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'submission_date' => $now->format('Y-m-d'), 'submission_time' => $now->format('H:i:s'), 'status' => 'New'
            ]);
            $pdo->commit();
            
            unset($_SESSION['csrf_token']);

            // ================================================================
            // EMAIL NOTIFICATION — sent only after the DB insert succeeded.
            // A failure here is caught and logged, and NEVER rolls back or
            // deletes the quote request that was already saved above.
            // ================================================================
            try {
                send_quote_notification_email([
                    'full_name' => $fullName,
                    'company_name' => $companyName,
                    'email' => $email,
                    'phone' => $phone,
                    'country' => $country,
                    'state' => $state,
                    'city' => $city,
                    'industry' => $industry,
                    'product_category' => $productCategory,
                    'technology_product' => $technologyProduct,
                    'packaging_product' => $packagingProduct,
                    'project_description' => $projectDescription,
                    'estimated_budget' => $estimatedBudget,
                    'reference_files' => $referenceFilesStr,
                ], $quoteId);
            } catch (Throwable $mailError) {
                // Email failure must never affect the already-saved quote request.
                error_log('[Quote Notification Email] ' . $mailError->getMessage());
            }

            // ================================================================
            // SUCCESS RESPONSE — response format is unchanged
            // ================================================================
            echo json_encode(['success' => true, 'message' => 'Request submitted successfully.', 'quote_id' => $quoteId]);
        } catch (Throwable $e) {
            error_log('[Quote Submit] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'An error occurred.']);
        }
        exit;
    }
    
    // Show form HTML
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Get a Quote | Eswar Techno Solutions</title>
        <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect fill='%230B1F3A' width='100' height='100'/><circle cx='50' cy='50' r='40' fill='%23D4AF37'/></svg>">
        <style>
            #site-header:empty { min-height: 80px; }

            @import url('https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600&family=Manrope:wght@400;500;600;700&display=swap');
            :root {
                --navy-950: #061224; --navy-900: #0A1B33; --navy-800: #123061; --navy-700: #1A3E75;
                --gold-500: #D4AF37; --gold-400: #E4C766; --gold-100: #F7ECC9;
                --ice-100: #F5F7FB; --ice-200: #EAEFF6; --white: #FFFFFF;
                --slate-600: #5B6472; --slate-500: #7A8394; --slate-300: #C6CCD6;
                --success-500: #1F9D6C; --danger-500: #D8483E;
                --card-shadow: 0 20px 50px rgba(6, 18, 36, 0.10);
                --card-shadow-hover: 0 26px 60px rgba(6, 18, 36, 0.14);
                --radius-md: 14px; --radius-lg: 22px; --radius-pill: 999px;
                --font-display: 'Fraunces', Georgia, serif; --font-body: 'Manrope', sans-serif;
            }
            *, *::before, *::after { box-sizing: border-box; }
            html { scroll-behavior: smooth; }
            body { margin: 0; font-family: var(--font-body); color: var(--navy-900); background: var(--ice-100); -webkit-font-smoothing: antialiased; overflow-x: hidden; }
            button { font-family: inherit; cursor: pointer; border: none; }
            .container { max-width: 1240px; margin: 0 auto; padding: 0 24px; }
            :focus-visible { outline: 3px solid var(--gold-500); outline-offset: 3px; }

            .admin-link { position: fixed; top: 20px; right: 20px; z-index: 1000; }
            .admin-link a { padding: 10px 16px; background: var(--navy-900); color: var(--white); border-radius: var(--radius-pill); text-decoration: none; font-size: 12px; font-weight: 700; transition: all 0.3s; }
            .admin-link a:hover { background: var(--gold-500); color: var(--navy-900); }

            /* ============================================================
               HERO — background image with a solid readability overlay
               (no gradients-as-decoration, just a flat darkening layer)
               Image file: assets/images/hero-background.jpg
               ============================================================ */
            .hero {
                position: relative;
                min-height: 72vh;
                display: flex;
                flex-direction: column;
                justify-content: center;
                background-color: var(--navy-950);
                background-image:
                    linear-gradient(rgba(6, 18, 36, 0.82), rgba(6, 18, 36, 0.82)),
                    url('assets/images/hero-background.jpg');
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                padding: 120px 0 100px;
                overflow: hidden;
            }
            .hero-inner { position: relative; z-index: 2; text-align: center; }
            .eyebrow { font-size: 12.5px; letter-spacing: 3px; text-transform: uppercase; color: var(--gold-400); font-weight: 700; margin: 0 0 22px; }
            .hero-title { font-family: var(--font-display); font-weight: 500; font-size: clamp(2.4rem, 5vw, 4rem); line-height: 1.08; color: var(--white); margin: 0 auto 22px; max-width: 920px; }
            .hero-subtitle { font-size: 1.1rem; color: var(--slate-300); max-width: 620px; margin: 0 auto 38px; line-height: 1.7; }
            .btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; border-radius: var(--radius-pill); font-weight: 700; font-size: 15.5px; padding: 17px 34px; transition: all 0.3s ease; }
            .btn-gold { background: var(--gold-500); color: var(--navy-950); box-shadow: 0 10px 24px rgba(212, 175, 55, 0.3); }
            .btn-gold:hover { background: var(--gold-400); transform: translateY(-2px); box-shadow: 0 14px 30px rgba(212, 175, 55, 0.4); }
            .btn-navy { background: var(--navy-900); color: var(--white); box-shadow: 0 10px 22px rgba(6,18,36,0.24); }
            .btn-navy:hover { background: var(--navy-800); transform: translateY(-2px); }
            .btn-ghost { background: var(--white); border: 1.5px solid var(--ice-200); color: var(--navy-800); padding: 14px 26px; border-radius: var(--radius-pill); }
            .btn-ghost:hover { border-color: var(--navy-800); background: var(--ice-100); }

            /* ============================================================
               QUOTE SECTION — subtle technology-themed background, kept
               light so form text stays fully legible (professional, not
               glassy: solid white overlay, no blur).
               Image file: assets/images/technology-pattern-background.jpg
               ============================================================ */
            .quote-section {
                position: relative;
                padding: 100px 0 120px;
                background-color: var(--ice-100);
                background-image:
                    linear-gradient(180deg, rgba(245, 247, 251, 0.97), rgba(245, 247, 251, 0.97)),
                    url('assets/images/technology-pattern-background.jpg');
                background-size: cover;
                background-position: center top;
                background-repeat: no-repeat;
            }
            .section-head { text-align: center; max-width: 640px; margin: 0 auto 48px; }
            .section-head h2 { font-family: var(--font-display); font-size: clamp(1.8rem, 3vw, 2.5rem); color: var(--navy-900); margin: 12px 0 14px; }
            .section-head p { color: var(--slate-600); font-size: 15px; line-height: 1.7; margin: 0; }

            .progress-rail { max-width: 760px; margin: 0 auto 48px; display: flex; align-items: center; justify-content: space-between; position: relative; }
            .progress-rail::before { content: ''; position: absolute; left: 24px; right: 24px; top: 15px; height: 2px; background: var(--ice-200); z-index: 0; }
            .rail-fill { position: absolute; left: 24px; top: 15px; height: 2px; background: var(--gold-500); z-index: 1; transition: width 0.4s ease; }
            .rail-step { position: relative; z-index: 2; flex: 1; display: flex; flex-direction: column; align-items: center; gap: 8px; background: transparent; border: none; padding: 0; cursor: pointer; }
            .rail-dot { width: 32px; height: 32px; border-radius: 50%; background: var(--white); border: 2px solid var(--ice-200); display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; color: var(--slate-500); transition: all 0.3s ease; }
            .rail-step.is-active .rail-dot { border-color: var(--gold-500); color: var(--navy-900); background: var(--gold-100); box-shadow: 0 0 0 5px rgba(212,175,55,0.16); }
            .rail-step.is-done .rail-dot { border-color: var(--navy-900); background: var(--navy-900); color: var(--gold-400); }

            /* ============================================================
               FORM CARD — solid professional card (explicitly NOT glass:
               no backdrop-filter, no translucency), clean shadow only.
               ============================================================ */
            .glass-shell { position: relative; max-width: 900px; margin: 0 auto; }
            .glass-card { position: relative; background: var(--white); border: 1px solid var(--ice-200); border-radius: var(--radius-lg); box-shadow: var(--card-shadow); padding: 52px 56px 44px; overflow: hidden; }
            .form-step { display: none; }
            .form-step.is-visible { display: block; animation: fade-up 0.4s ease forwards; }
            @keyframes fade-up { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: translateY(0); } }

            .step-heading { display: flex; align-items: baseline; gap: 12px; margin-bottom: 8px; }
            .step-heading h3 { font-family: var(--font-display); font-size: 1.5rem; color: var(--navy-900); margin: 0; }
            .step-subtext { color: var(--slate-600); font-size: 13.5px; margin: 0 0 26px; }
            .field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 22px 24px; }
            .field-grid .span-2 { grid-column: 1 / -1; }
            @media (max-width: 640px) { .field-grid { grid-template-columns: 1fr; } }

            .field { display: flex; flex-direction: column; }
            .field label { font-size: 13px; font-weight: 700; color: var(--navy-800); margin-bottom: 8px; }
            .field label .req { color: var(--gold-500); }
            .field input, .field select, .field textarea { font-family: var(--font-body); font-size: 14.5px; color: var(--navy-900); background: var(--white); border: 1.5px solid var(--ice-200); border-radius: 10px; padding: 13px 16px; transition: all 0.2s ease; width: 100%; }
            .field select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9'%3E%3Cpath fill='none' stroke='%235B6472' stroke-width='2' d='M1 1l6 6 6-6'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 16px center; padding-right: 40px; }
            .field textarea { resize: vertical; min-height: 110px; line-height: 1.6; }
            .field input:hover, .field select:hover, .field textarea:hover { border-color: var(--slate-300); }
            .field input:focus, .field select:focus, .field textarea:focus { outline: none; border-color: var(--gold-500); box-shadow: 0 0 0 4px rgba(212,175,55,0.14); }
            .field .field-error { font-size: 12.5px; color: var(--danger-500); margin-top: 6px; display: none; }
            .field.has-error input, .field.has-error select, .field.has-error textarea { border-color: var(--danger-500); }
            .field.has-error .field-error { display: block; }
            .field-hint { font-size: 12px; color: var(--slate-500); margin-top: 6px; }

            .product-options { display: none; flex-wrap: wrap; gap: 10px; margin-top: 22px; }
            .product-options.is-visible { display: flex; }
            .chip input { position: absolute; opacity: 0; }
            .chip label { display: inline-flex; align-items: center; padding: 10px 18px; border-radius: var(--radius-pill); border: 1.5px solid var(--ice-200); background: var(--white); font-size: 13px; font-weight: 600; color: var(--navy-800); cursor: pointer; transition: all 0.2s ease; margin: 0; }
            .chip label:hover { border-color: var(--slate-300); }
            .chip input:checked + label { background: var(--navy-900); border-color: var(--navy-900); color: var(--gold-400); }

            .upload-zone { border: 1.5px dashed var(--slate-300); border-radius: var(--radius-md); background: var(--ice-100); padding: 32px 20px; text-align: center; cursor: pointer; transition: all 0.25s ease; }
            .upload-zone:hover, .upload-zone.is-dragover { border-color: var(--gold-500); background: rgba(212,175,55,0.06); }
            .upload-zone p { margin: 0; color: var(--slate-600); font-size: 13.5px; }
            .upload-zone input { display: none; }
            .file-list { display: flex; flex-direction: column; gap: 8px; margin-top: 14px; }
            .file-chip { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; background: var(--white); border: 1px solid var(--ice-200); border-radius: 10px; font-size: 12.5px; }
            .file-chip button { background: none; color: var(--slate-500); font-size: 15px; }

            .agreement { display: flex; align-items: flex-start; gap: 12px; padding: 18px 20px; background: var(--ice-100); border-radius: 10px; margin: 8px 0; }
            .agreement input { width: 18px; height: 18px; accent-color: var(--navy-900); margin-top: 3px; }
            .agreement label { font-size: 13px; color: var(--slate-600); line-height: 1.6; }
            .agreement a { color: var(--navy-900); font-weight: 700; text-decoration: underline; }

            .step-controls { display: flex; justify-content: space-between; align-items: center; margin-top: 36px; gap: 14px; }
            .btn-submit { width: 100%; padding: 19px 0; font-size: 16px; position: relative; min-height: 60px; }
            .btn-submit .btn-label, .btn-submit .btn-loading { display: flex; align-items: center; justify-content: center; gap: 10px; }
            .btn-submit .btn-loading { display: none; }
            .btn-submit.is-loading .btn-label { display: none; }
            .btn-submit.is-loading .btn-loading { display: flex; }
            .spinner { width: 18px; height: 18px; border-radius: 50%; border: 2.5px solid rgba(255,255,255,0.35); border-top-color: #fff; animation: spin 0.8s linear infinite; }
            @keyframes spin { to { transform: rotate(360deg); } }

            /* ============================================================
               SUCCESS MODAL — stays open until the user closes it. No
               auto-dismiss timer anywhere in the JS below.
               ============================================================ */
            .success-overlay { position: fixed; inset: 0; z-index: 2000; background: rgba(6, 18, 36, 0.7); display: flex; align-items: center; justify-content: center; opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s ease; padding: 20px; }
            .success-overlay.is-open { opacity: 1; visibility: visible; }
            .success-modal { position: relative; background: var(--white); border-radius: var(--radius-lg); padding: 52px 44px 44px; max-width: 460px; width: 100%; text-align: center; box-shadow: var(--card-shadow-hover); transform: scale(0.92) translateY(16px); transition: transform 0.3s ease; }
            .success-overlay.is-open .success-modal { transform: scale(1) translateY(0); }
            .success-close { position: absolute; top: 16px; right: 16px; width: 36px; height: 36px; border-radius: 50%; background: var(--ice-100); color: var(--navy-800); font-size: 18px; line-height: 1; display: flex; align-items: center; justify-content: center; transition: all 0.2s ease; }
            .success-close:hover { background: var(--ice-200); }
            .success-check { width: 92px; height: 92px; margin: 0 auto 26px; border-radius: 50%; background: var(--success-500); display: flex; align-items: center; justify-content: center; }
            .success-check svg { width: 44px; height: 44px; stroke: #fff; stroke-width: 3; fill: none; stroke-linecap: round; stroke-linejoin: round; }
            .success-modal h3 { font-family: var(--font-display); font-size: 1.6rem; color: var(--navy-900); margin: 0 0 10px; }
            .success-modal p { color: var(--slate-600); font-size: 14.5px; line-height: 1.7; margin: 0 0 22px; }
            .quote-id-badge { display: inline-flex; flex-direction: column; gap: 2px; background: var(--ice-100); border: 1px dashed var(--slate-300); border-radius: var(--radius-md); padding: 14px 28px; margin-bottom: 26px; }
            .quote-id-badge .qid-label { font-size: 11px; letter-spacing: 1.5px; text-transform: uppercase; color: var(--slate-500); }
            .quote-id-badge .qid-value { font-family: var(--font-display); font-size: 1.3rem; color: var(--navy-900); font-weight: 600; }
            .quote-id-note { font-size: 12.5px; color: var(--slate-500); margin: 0 0 24px; }

            @media (max-width: 900px) { .glass-card { padding: 40px 26px 32px; } }
            @media (max-width: 560px) {
                .hero { padding: 80px 0 80px; }
                .step-controls { flex-direction: column-reverse; }
                .step-controls .btn { width: 100%; }
                .success-modal { padding: 44px 26px 34px; }
            }
        </style>
    </head>
    <body>
        <div id="site-header"></div>

    <div class="admin-link">
        <?php if (is_admin()): ?>
            <a href="?page=admin">📊 Admin</a>
            <a href="?page=logout" style="margin-left: 8px;">🚪 Logout</a>
        <?php else: ?>
            <a href="?page=login">🔐 Admin Login</a>
        <?php endif; ?>
    </div>

    <main>

    <section class="hero">
        <div class="container hero-inner">
            <p class="eyebrow">Request a Professional Quotation</p>
            <h1 class="hero-title">Let's Build Something Amazing</h1>
            <p class="hero-subtitle">Tell us about your project and receive a customized quotation within 24 hours.</p>
            <div>
                <a href="#quote-form" class="btn btn-gold">Get Started &#8594;</a>
            </div>
        </div>
    </section>

    <section class="quote-section" id="quote-form">
        <div class="container">
            <div class="section-head">
                <p class="eyebrow">Get Your Quote</p>
                <h2>Tell Us About Your Project</h2>
                <p>Complete the six short steps below.</p>
            </div>

            <nav class="progress-rail">
                <div class="rail-fill"></div>
                <button type="button" class="rail-step is-active"><span class="rail-dot">1</span></button>
                <button type="button" class="rail-step"><span class="rail-dot">2</span></button>
                <button type="button" class="rail-step"><span class="rail-dot">3</span></button>
                <button type="button" class="rail-step"><span class="rail-dot">4</span></button>
                <button type="button" class="rail-step"><span class="rail-dot">5</span></button>
                <button type="button" class="rail-step"><span class="rail-dot">6</span></button>
            </nav>

            <div class="glass-shell">
                <div class="glass-card">
                    <form id="quote-form-element" novalidate enctype="multipart/form-data" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                        <div style="position:absolute;left:-9999px;">
                            <input type="text" name="website_hp" autocomplete="off">
                        </div>

                        <!-- STEP 1: Personal Information -->
                        <div class="form-step is-visible">
                            <div class="step-heading"><h3>Personal Information</h3></div>
                            <p class="step-subtext">Your name, email and phone so we can reach you.</p>
                            <div class="field-grid">
                                <div class="field">
                                    <label for="full_name">Full Name <span class="req">*</span></label>
                                    <input type="text" id="full_name" name="full_name" required placeholder="Enter your full name">
                                    <span class="field-error"></span>
                                </div>
                                <div class="field">
                                    <label for="company_name">Company Name</label>
                                    <input type="text" id="company_name" name="company_name" placeholder="Enter your company name">
                                </div>
                                <div class="field">
                                    <label for="email">Email Address <span class="req">*</span></label>
                                    <input type="email" id="email" name="email" required placeholder="you@company.com">
                                    <span class="field-error"></span>
                                </div>
                                <div class="field">
                                    <label for="phone">Phone Number <span class="req">*</span></label>
                                    <input type="tel" id="phone" name="phone" required placeholder="+91 98765 43210">
                                    <span class="field-error"></span>
                                </div>
                            </div>
                            <div class="step-controls">
                                <span></span>
                                <button type="button" class="btn btn-navy" data-next-step>Continue &#8594;</button>
                            </div>
                        </div>

                        <!-- STEP 2: Company Information (location) -->
                        <div class="form-step">
                            <div class="step-heading"><h3>Company Information</h3></div>
                            <p class="step-subtext">Where is your business located?</p>
                            <div class="field-grid">
                                <div class="field">
                                    <label for="country">Country <span class="req">*</span></label>
                                    <select id="country" name="country" required>
                                        <option value="">Select country</option>
                                        <option value="India" selected>India</option>
                                        <option value="United States">United States</option>
                                        <option value="Other">Other</option>
                                    </select>
                                    <span class="field-error"></span>
                                </div>
                                <div class="field">
                                    <label for="state">State <span class="req">*</span></label>
                                    <input type="text" id="state" name="state" required placeholder="e.g. Karnataka">
                                    <span class="field-error"></span>
                                </div>
                                <div class="field span-2">
                                    <label for="city">City <span class="req">*</span></label>
                                    <input type="text" id="city" name="city" required placeholder="e.g. Bengaluru">
                                    <span class="field-error"></span>
                                </div>
                            </div>
                            <div class="step-controls">
                                <button type="button" class="btn btn-ghost" data-prev-step>&#8592; Back</button>
                                <button type="button" class="btn btn-navy" data-next-step>Continue &#8594;</button>
                            </div>
                        </div>

                        <!-- STEP 3: Company Information (industry & budget) -->
                        <div class="form-step">
                            <div class="step-heading"><h3>Business Details</h3></div>
                            <p class="step-subtext">A little about your industry and budget.</p>
                            <div class="field-grid">
                                <div class="field">
                                    <label for="industry">Industry</label>
                                    <select id="industry" name="industry">
                                        <option value="">Select industry</option>
                                        <option value="Manufacturing">Manufacturing</option>
                                        <option value="IT">IT & Software</option>
                                        <option value="Retail">Retail</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="field">
                                    <label for="estimated_budget">Estimated Budget</label>
                                    <input type="text" id="estimated_budget" name="estimated_budget" placeholder="₹2,00,000 – ₹5,00,000">
                                </div>
                            </div>
                            <div class="step-controls">
                                <button type="button" class="btn btn-ghost" data-prev-step>&#8592; Back</button>
                                <button type="button" class="btn btn-navy" data-next-step>Continue &#8594;</button>
                            </div>
                        </div>

                        <!-- STEP 4: Project Information (product category) -->
                        <div class="form-step">
                            <div class="step-heading"><h3>What Do You Need?</h3></div>
                            <p class="step-subtext">Select the product category that best fits your project.</p>
                            <div class="field-grid">
                                <div class="field span-2">
                                    <label for="product_category">Product Category <span class="req">*</span></label>
                                    <select id="product_category" name="product_category" required>
                                        <option value="" selected disabled>Select Product Category</option>
                                        <option value="technology">Technology</option>
                                        <option value="packaging">Packaging</option>
                                        <option value="both">Both</option>
                                    </select>
                                    <span class="field-error"></span>
                                </div>
                            </div>
                            <div class="product-options" id="tech-options">
                                <span class="chip"><input type="radio" name="technology_product" id="t1" value="Website"><label for="t1">Website</label></span>
                                <span class="chip"><input type="radio" name="technology_product" id="t2" value="Software"><label for="t2">Software</label></span>
                                <span class="chip"><input type="radio" name="technology_product" id="t3" value="Mobile App"><label for="t3">Mobile App</label></span>
                                <span class="chip"><input type="radio" name="technology_product" id="t4" value="ERP"><label for="t4">ERP</label></span>
                                <span class="chip"><input type="radio" name="technology_product" id="t5" value="Cloud"><label for="t5">Cloud</label></span>
                            </div>
                            <div class="product-options" id="pkg-options">
                                <span class="chip"><input type="radio" name="packaging_product" id="p1" value="Corrugated"><label for="p1">Corrugated</label></span>
                                <span class="chip"><input type="radio" name="packaging_product" id="p2" value="VCI"><label for="p2">VCI</label></span>
                                <span class="chip"><input type="radio" name="packaging_product" id="p3" value="Bubble Wrap"><label for="p3">Bubble Wrap</label></span>
                                <span class="chip"><input type="radio" name="packaging_product" id="p4" value="Foam"><label for="p4">Foam</label></span>
                                <span class="chip"><input type="radio" name="packaging_product" id="p5" value="Custom"><label for="p5">Custom</label></span>
                            </div>
                            <div class="step-controls">
                                <button type="button" class="btn btn-ghost" data-prev-step>&#8592; Back</button>
                                <button type="button" class="btn btn-navy" data-next-step>Continue &#8594;</button>
                            </div>
                        </div>

                        <!-- STEP 5: Project Information (description & files) -->
                        <div class="form-step">
                            <div class="step-heading"><h3>Project Requirements</h3></div>
                            <p class="step-subtext">Describe your project and attach any reference files.</p>
                            <div class="field-grid">
                                <div class="field span-2">
                                    <label for="project_description">Project Description <span class="req">*</span></label>
                                    <textarea id="project_description" name="project_description" required placeholder="Tell us about your project..."></textarea>
                                    <span class="field-error"></span>
                                </div>
                                <div class="field span-2">
                                    <label for="ref_files">Reference Files (optional)</label>
                                    <div class="upload-zone" id="upload-zone" tabindex="0">
                                        <p>Drag & drop files or click to browse (max 5 files, 20MB each)</p>
                                        <input type="file" id="ref_files" name="reference_files[]" multiple accept=".pdf,.doc,.docx,.zip,.rar,.png,.jpg,.jpeg">
                                    </div>
                                    <div class="file-list" id="file-list"></div>
                                </div>
                            </div>
                            <div class="step-controls">
                                <button type="button" class="btn btn-ghost" data-prev-step>&#8592; Back</button>
                                <button type="button" class="btn btn-navy" data-next-step>Continue &#8594;</button>
                            </div>
                        </div>

                        <!-- STEP 6: Review & Submit -->
                        <div class="form-step">
                            <div class="step-heading"><h3>Review & Submit</h3></div>
                            <p class="step-subtext">Please confirm your details before submitting.</p>
                            <div id="review-summary" style="margin-bottom: 26px;"></div>
                            <div class="agreement">
                                <input type="checkbox" id="agree_terms" name="agree_terms">
                                <label for="agree_terms">I agree to the Privacy Policy and Terms of Service. <span class="req">*</span></label>
                            </div>
                            <div class="step-controls">
                                <button type="button" class="btn btn-ghost" data-prev-step>&#8592; Back</button>
                                <button type="submit" class="btn btn-gold btn-submit" id="submit-btn">
                                    <span class="btn-label">Submit Quote Request &#8594;</span>
                                    <span class="btn-loading"><span class="spinner"></span> Submitting...</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    </main>

    <!-- ============================================================
         SUCCESS MODAL — remains open indefinitely. It only closes when
         the user clicks the X or the Close button (see JS: no
         setTimeout auto-close anywhere below).
         ============================================================ -->
    <div class="success-overlay" id="success-overlay">
        <div class="success-modal">
            <button type="button" class="success-close" id="success-close-x" aria-label="Close">&times;</button>
            <div class="success-check"><svg viewBox="0 0 24 24"><polyline points="4,13 9,18 20,6"/></svg></div>
            <h3>Quote Request Submitted Successfully</h3>
            <p>Your quote request has been received. Our experts will contact you within 24 hours.</p>
            <div class="quote-id-badge">
                <span class="qid-label">Your Quote ID</span>
                <span class="qid-value" id="success-quote-id">—</span>
            </div>
            <p class="quote-id-note">Please keep this Quote ID for future reference.</p>
            <button type="button" class="btn btn-navy" id="success-close-btn">Close</button>
        </div>
    </div>

    <script>
    (function() {
        'use strict';
        const STEPS = 6;
        let currentStep = 0;
        let selectedFiles = [];

        document.addEventListener('DOMContentLoaded', function() {
            attachEventListeners();
            attachFormHandlers();
            initCategorySelection();
            initFileUpload();
            initSuccessModalClose();
        });

        function attachEventListeners() {
            document.querySelectorAll('[data-next-step]').forEach(btn => {
                btn.addEventListener('click', () => goToStep(currentStep + 1));
            });
            document.querySelectorAll('[data-prev-step]').forEach(btn => {
                btn.addEventListener('click', () => goToStep(currentStep - 1));
            });
            document.querySelectorAll('.rail-step').forEach((dot, idx) => {
                dot.addEventListener('click', () => {
                    if (idx < currentStep) goToStep(idx);
                });
            });
        }

        function goToStep(nextIndex) {
            if (nextIndex < 0 || nextIndex >= STEPS) return;
            if (nextIndex > currentStep && !validateStep(currentStep)) return;
            currentStep = nextIndex;
            renderStep();
            document.querySelector('.glass-shell').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function renderStep() {
            document.querySelectorAll('.form-step').forEach((el, idx) => {
                el.classList.toggle('is-visible', idx === currentStep);
            });
            document.querySelectorAll('.rail-step').forEach((el, idx) => {
                el.classList.toggle('is-active', idx === currentStep);
                el.classList.toggle('is-done', idx < currentStep);
            });
            const pct = (currentStep / (STEPS - 1)) * 100;
            document.querySelector('.rail-fill').style.width = pct + '%';
            if (currentStep === STEPS - 1) buildReviewSummary();
        }

        function clearFieldError(input) {
            const field = input.closest('.field');
            if (field) {
                field.classList.remove('has-error');
                const err = field.querySelector('.field-error');
                if (err) err.textContent = '';
            }
        }

        function setFieldError(input, message) {
            const field = input.closest('.field');
            if (field) {
                field.classList.add('has-error');
                const err = field.querySelector('.field-error');
                if (err) err.textContent = message;
            }
        }

        function validateStep(stepIndex) {
            let valid = true;
            const stepEl = document.querySelectorAll('.form-step')[stepIndex];
            // Required text/select fields per step (product_category validated separately below)
            const requiredFields = [['full_name', 'email', 'phone'], ['country', 'state', 'city'], [], [], ['project_description'], []];
            (requiredFields[stepIndex] || []).forEach(name => {
                const input = stepEl.querySelector('[name="' + name + '"]');
                if (input && !input.value.trim()) {
                    valid = false;
                    setFieldError(input, 'Required');
                } else if (input) {
                    clearFieldError(input);
                }
            });

            // Step 4 (index 3): Product Category dropdown is required
            if (stepIndex === 3) {
                const categorySelect = stepEl.querySelector('#product_category');
                if (categorySelect && !categorySelect.value) {
                    valid = false;
                    setFieldError(categorySelect, 'Please select a product category');
                } else if (categorySelect) {
                    clearFieldError(categorySelect);
                }
            }

            if (stepIndex === STEPS - 1 && !document.getElementById('agree_terms').checked) valid = false;
            return valid;
        }

        function buildReviewSummary() {
            const form = document.getElementById('quote-form-element');
            const fields = ['full_name', 'company_name', 'email', 'phone', 'country', 'city', 'industry', 'product_category', 'estimated_budget'];
            let html = '';
            fields.forEach(name => {
                const el = form.querySelector('[name="' + name + '"]');
                const value = el ? (el.tagName === 'SELECT' ? (el.options[el.selectedIndex] ? el.options[el.selectedIndex].text : '') : el.value.trim()) : '';
                if (value) html += '<div style="display:flex;justify-content:space-between;gap:16px;padding:12px 16px;background:var(--ice-100);border:1px solid var(--ice-200);border-radius:10px;font-size:13.5px;margin-bottom:8px;"><span>' + name.replace(/_/g, ' ').toUpperCase() + '</span><strong>' + value + '</strong></div>';
            });
            document.getElementById('review-summary').innerHTML = html || '<p style="color:var(--slate-500);">Details will appear as you fill the form.</p>';
        }

        function initCategorySelection() {
            const select = document.getElementById('product_category');
            if (!select) return;
            select.addEventListener('change', () => {
                const value = select.value;
                document.getElementById('tech-options').classList.toggle('is-visible', value === 'technology' || value === 'both');
                document.getElementById('pkg-options').classList.toggle('is-visible', value === 'packaging' || value === 'both');
                clearFieldError(select);
            });
        }

        function initFileUpload() {
            const zone = document.getElementById('upload-zone');
            const input = document.getElementById('ref_files');
            if (!zone || !input) return;

            zone.addEventListener('click', () => input.click());
            zone.addEventListener('drop', (e) => { e.preventDefault(); zone.classList.remove('is-dragover'); handleFiles(e.dataTransfer.files); });
            zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.classList.add('is-dragover'); });
            zone.addEventListener('dragleave', () => zone.classList.remove('is-dragover'));
            input.addEventListener('change', () => handleFiles(input.files));

            function handleFiles(fileList) {
                Array.from(fileList).forEach(file => {
                    if (selectedFiles.length >= 5) return;
                    const ext = file.name.split('.').pop().toLowerCase();
                    if (!/^(pdf|doc|docx|zip|rar|png|jpg|jpeg)$/.test(ext)) return;
                    if (file.size > 20 * 1024 * 1024) return;
                    selectedFiles.push(file);
                });
                syncFiles();
                renderFileList();
            }

            function syncFiles() {
                const dt = new DataTransfer();
                selectedFiles.forEach(f => dt.items.add(f));
                input.files = dt.files;
            }

            function renderFileList() {
                const list = document.getElementById('file-list');
                list.innerHTML = '';
                selectedFiles.forEach((file, idx) => {
                    const chip = document.createElement('div');
                    chip.className = 'file-chip';
                    chip.innerHTML = '<span>' + file.name + ' · ' + (file.size / 1024 / 1024).toFixed(1) + 'MB</span><button type="button">×</button>';
                    chip.querySelector('button').addEventListener('click', () => {
                        selectedFiles.splice(idx, 1);
                        syncFiles();
                        renderFileList();
                    });
                    list.appendChild(chip);
                });
            }
        }

        // ====================================================================
        // Success modal: opens on successful submit and stays open until the
        // user explicitly clicks the X or Close button. No auto-dismiss timer.
        // ====================================================================
        function initSuccessModalClose() {
            const closeModal = () => {
                document.getElementById('success-overlay').classList.remove('is-open');
                location.reload();
            };
            document.getElementById('success-close-x').addEventListener('click', closeModal);
            document.getElementById('success-close-btn').addEventListener('click', closeModal);
        }

        function attachFormHandlers() {
            document.getElementById('quote-form-element').addEventListener('submit', (e) => {
                e.preventDefault();
                if (!validateStep(STEPS - 1)) return;

                const btn = document.getElementById('submit-btn');
                btn.classList.add('is-loading');

                const formData = new FormData(document.getElementById('quote-form-element'));

                fetch('', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(data => {
                        btn.classList.remove('is-loading');
                        if (data.success) {
                            // Show the success modal — it will remain open until
                            // the user manually closes it (see initSuccessModalClose).
                            document.getElementById('success-quote-id').textContent = data.quote_id;
                            document.getElementById('success-overlay').classList.add('is-open');
                        } else {
    let errorMessage = data.message || 'Error submitting form.';

    if (data.errors && typeof data.errors === 'object') {
        const errorList = Object.entries(data.errors)
            .map(([field, message]) => `${field}: ${message}`)
            .join('\n');

        if (errorList) {
            errorMessage += '\n\n' + errorList;
        }
    }

    alert(errorMessage);
}
                    })
                    .catch(() => { btn.classList.remove('is-loading'); alert('Network error.'); });
            });
        }
    })();
    </script>

    
    <script>
    function etsInclude(url, targetSelector) {
      var etstarget = document.querySelector(targetSelector);
      return fetch(url)
        .then(function (res) {
          if (!res.ok) throw new Error('Failed to load ' + url + ' (' + res.status + ')');
          return res.text();
        })
        .then(function (html) {
          etstarget.innerHTML = html;
          // Scripts inserted via innerHTML do not execute automatically.
          // Re-create each <script> tag so header.html / footer.html JS runs.
          etstarget.querySelectorAll('script').forEach(function (oldScript) {
            var newScript = document.createElement('script');
            if (oldScript.src) {
              newScript.src = oldScript.src;
            } else {
              newScript.textContent = oldScript.textContent;
            }
            oldScript.replaceWith(newScript);
          });
          if (window.ScrollTrigger) ScrollTrigger.refresh();
          return etstarget;
        })
        .catch(function (err) {
          console.error('[etsInclude]', err);
          if (etstarget) etstarget.innerHTML = '';
        });
    }

    etsInclude('header.html', '#site-header');
    </script>

    <!-- ============================================
         COMPLETE FOOTER CODE START
         Paste the complete footer code here
         ============================================ -->


<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
  /* ============================================================
     TOKENS
  ============================================================ */
  :root {
    --ft-navy:        #0b2545;
    --ft-navy-deep:   #071a33;
    --ft-navy-mid:    #0f3060;
    --ft-green:       #2e6b4e;
    --ft-green-light: #3a8762;
    --ft-gold:        #b6892f;
    --ft-gold-light:  #d4a843;
    --ft-white:       #ffffff;
    --ft-white-80:    rgba(255,255,255,.80);
    --ft-white-55:    rgba(255,255,255,.55);
    --ft-white-30:    rgba(255,255,255,.30);
    --ft-white-12:    rgba(255,255,255,.12);
    --ft-white-08:    rgba(255,255,255,.08);
    --ft-border:      rgba(255,255,255,.13);
    --ft-font:        'Poppins', 'Segoe UI', Arial, sans-serif;
    --ft-ease:        cubic-bezier(0.65, 0, 0.35, 1);
    --ft-ease-out:    cubic-bezier(0.22, 1, 0.36, 1);
  }

  /* ============================================================
     FOOTER SHELL
  ============================================================ */
  .ets-footer {
    position: relative;
    background:
      linear-gradient(160deg, #071a33 0%, #0b2545 42%, #0d2e52 72%, #071a33 100%);
    font-family: var(--ft-font);
    overflow: hidden;
  }

  /* Ambient orbs — decorative only, purely CSS */
  .ets-footer::before,
  .ets-footer::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
    filter: blur(80px);
    opacity: 0.18;
  }
  .ets-footer::before {
    width: 480px;
    height: 480px;
    background: var(--ft-green);
    top: -120px;
    right: -80px;
  }
  .ets-footer::after {
    width: 360px;
    height: 360px;
    background: var(--ft-gold);
    bottom: 60px;
    left: -60px;
  }

  /* Gold top-border accent line */
  .ets-footer__accent {
    position: relative;
    height: 3px;
    background: linear-gradient(90deg,
      transparent 0%,
      var(--ft-gold) 30%,
      var(--ft-green-light) 70%,
      transparent 100%);
  }

  /* ============================================================
     MAIN BODY
  ============================================================ */
  .ets-footer__body {
    position: relative;
    z-index: 1;
    max-width: 1440px;
    margin: 0 auto;
    padding: 72px 6vw 56px;
    display: grid;
    grid-template-columns: 1.4fr 1fr 1fr 1.2fr;
    gap: 48px 40px;
  }

  /* ============================================================
     COLUMN HEADINGS
  ============================================================ */
  .ets-footer__col-title {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2.4px;
    text-transform: uppercase;
    color: var(--ft-gold);
    margin: 0 0 22px;
    position: relative;
    padding-bottom: 14px;
  }
  .ets-footer__col-title::after {
    content: "";
    position: absolute;
    bottom: 0;
    left: 0;
    width: 28px;
    height: 2px;
    background: var(--ft-green-light);
    border-radius: 2px;
  }

  /* ============================================================
     COL 1 — BRAND
  ============================================================ */
  .ets-footer__brand {
    display: flex;
    flex-direction: column;
    gap: 0;
  }

  .ets-footer__logo-wrap {
    display: inline-flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 20px;
    text-decoration: none;
  }

  .ets-footer__logo {
    height: 52px;
    width: auto;
    filter: brightness(1.1);
    transition: filter 0.3s var(--ft-ease), transform 0.3s var(--ft-ease);
  }
  .ets-footer__logo-wrap:hover .ets-footer__logo {
    filter: brightness(1.3);
    transform: scale(1.04);
  }

  .ets-footer__company-name {
    font-size: 17px;
    font-weight: 700;
    color: var(--ft-white);
    line-height: 1.25;
    letter-spacing: 0.3px;
  }
  .ets-footer__company-name span {
    display: block;
    font-size: 10px;
    font-weight: 400;
    letter-spacing: 3px;
    color: var(--ft-gold);
    text-transform: uppercase;
    margin-top: 3px;
  }

  .ets-footer__tagline {
    font-size: 13.5px;
    font-weight: 400;
    line-height: 1.75;
    color: var(--ft-white-55);
    margin: 0 0 28px;
    max-width: 300px;
  }

  /* Divider */
  .ets-footer__divider {
    width: 48px;
    height: 2px;
    background: linear-gradient(90deg, var(--ft-gold), var(--ft-green-light));
    border-radius: 2px;
    margin-bottom: 28px;
  }

  /* Social icons */
  .ets-footer__social {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
  }

  .ets-footer__social-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: var(--ft-white-08);
    border: 1px solid var(--ft-border);
    color: var(--ft-white-80);
    text-decoration: none;
    font-size: 16px;
    transition:
      background 0.3s var(--ft-ease),
      border-color 0.3s var(--ft-ease),
      color 0.3s var(--ft-ease),
      transform 0.3s var(--ft-ease-out),
      box-shadow 0.3s var(--ft-ease);
    position: relative;
    overflow: hidden;
  }
  .ets-footer__social-link::before {
    content: "";
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: var(--ft-green);
    opacity: 0;
    transition: opacity 0.3s var(--ft-ease);
  }
  .ets-footer__social-link:hover {
    transform: translateY(-4px) scale(1.08);
    box-shadow: 0 8px 20px rgba(46,107,78,.38);
    border-color: var(--ft-green-light);
    color: var(--ft-white);
  }
  .ets-footer__social-link:hover::before { opacity: 1; }
  .ets-footer__social-link svg {
    position: relative;
    z-index: 1;
    width: 18px;
    height: 18px;
    fill: currentColor;
    transition: transform 0.3s var(--ft-ease-out);
  }
  .ets-footer__social-link:hover svg { transform: rotate(8deg) scale(1.1); }

  /* WhatsApp special color on hover */
  .ets-footer__social-link--wa:hover { box-shadow: 0 8px 20px rgba(37,211,102,.30); }

  /* ============================================================
     COL 2 — QUICK LINKS
  ============================================================ */
  .ets-footer__links {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
  }

  .ets-footer__links li { position: relative; }

  .ets-footer__link {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    color: var(--ft-white-55);
    text-decoration: none;
    font-size: 13.5px;
    font-weight: 400;
    padding: 7px 0;
    transition: color 0.28s var(--ft-ease), gap 0.28s var(--ft-ease);
  }
  .ets-footer__link::before {
    content: "";
    display: inline-block;
    width: 16px;
    height: 1.5px;
    background: var(--ft-gold);
    border-radius: 2px;
    transform: scaleX(0.4);
    transform-origin: left;
    transition: transform 0.3s var(--ft-ease), background 0.3s var(--ft-ease);
    flex-shrink: 0;
  }
  .ets-footer__link:hover {
    color: var(--ft-white);
  }
  .ets-footer__link:hover::before {
    transform: scaleX(1);
    background: var(--ft-green-light);
  }
  .ets-footer__link.is-current {
    color: var(--ft-gold-light);
    font-weight: 500;
  }
  .ets-footer__link.is-current::before {
    transform: scaleX(1);
    background: var(--ft-gold);
  }

  /* Sub-links (Technology Solutions, Packaging Solutions) */
  .ets-footer__links .sub {
    padding-left: 20px;
  }
  .ets-footer__links .sub .ets-footer__link {
    font-size: 12.5px;
    color: var(--ft-white-30);
  }
  .ets-footer__links .sub .ets-footer__link::before {
    width: 10px;
    background: var(--ft-white-30);
  }
  .ets-footer__links .sub .ets-footer__link:hover {
    color: var(--ft-white-80);
  }
  .ets-footer__links .sub .ets-footer__link:hover::before {
    background: var(--ft-green-light);
    transform: scaleX(1);
  }

  /* ============================================================
     COL 3 — SERVICES
  ============================================================ */
  .ets-footer__services {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
  }

  .ets-footer__service-item {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--ft-white-55);
    text-decoration: none;
    font-size: 13px;
    font-weight: 400;
    padding: 7px 0;
    border-bottom: 1px solid rgba(255,255,255,.05);
    transition: color 0.28s var(--ft-ease), padding-left 0.28s var(--ft-ease);
  }
  .ets-footer__service-item:last-child { border-bottom: none; }

  .ets-footer__service-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--ft-green);
    flex-shrink: 0;
    transition: background 0.28s var(--ft-ease), transform 0.28s var(--ft-ease-out);
  }

  .ets-footer__service-item:hover {
    color: var(--ft-white);
    padding-left: 4px;
  }
  .ets-footer__service-item:hover .ets-footer__service-dot {
    background: var(--ft-gold);
    transform: scale(1.5);
  }

  /* ============================================================
     COL 4 — CONTACT
  ============================================================ */
  .ets-footer__contact-list {
    list-style: none;
    margin: 0 0 28px;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .ets-footer__contact-item {
    display: flex;
    align-items: flex-start;
    gap: 13px;
  }

  .ets-footer__contact-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 8px;
    background: var(--ft-white-08);
    border: 1px solid var(--ft-border);
    flex-shrink: 0;
    margin-top: 1px;
    transition: background 0.3s var(--ft-ease), border-color 0.3s var(--ft-ease);
  }
  .ets-footer__contact-item:hover .ets-footer__contact-icon {
    background: rgba(46,107,78,.22);
    border-color: var(--ft-green);
  }
  .ets-footer__contact-icon svg {
    width: 16px;
    height: 16px;
    fill: var(--ft-gold);
    flex-shrink: 0;
  }

  .ets-footer__contact-text {
    display: flex;
    flex-direction: column;
    gap: 1px;
  }
  .ets-footer__contact-label {
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 1.6px;
    text-transform: uppercase;
    color: var(--ft-gold);
    margin-bottom: 2px;
  }
  .ets-footer__contact-value {
    font-size: 13px;
    color: var(--ft-white-80);
    line-height: 1.55;
    text-decoration: none;
    transition: color 0.25s var(--ft-ease);
  }
  a.ets-footer__contact-value:hover { color: var(--ft-white); }

  /* CTA buttons */
  .ets-footer__cta-group {
    display: flex;
    flex-direction: COLUMN;
    gap: 10px;
  }

  .ets-footer__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-decoration: none;
    font-family: var(--ft-font);
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.5px;
    padding: 12px 20px;
    border-radius: 8px;
    border: none;
    cursor: pointer;
    position: relative;
    overflow: hidden;
    transition:
      background 0.3s var(--ft-ease),
      transform 0.3s var(--ft-ease-out),
      box-shadow 0.3s var(--ft-ease);
  }
  .ets-footer__btn:focus-visible {
    outline: 2px solid var(--ft-gold);
    outline-offset: 2px;
  }

  /* Primary — Get Quote */
  .ets-footer__btn--primary {
    background: var(--ft-green);
    color: var(--ft-white);
  }
  .ets-footer__btn--primary:hover {
    background: var(--ft-green-light);
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(46,107,78,.36);
  }
  .ets-footer__btn--primary:active { transform: translateY(-1px) scale(.97); }

  /* Secondary — Maps */
  .ets-footer__btn--secondary {
    background: var(--ft-white-08);
    color: var(--ft-white-80);
    border: 1px solid var(--ft-border);
    backdrop-filter: blur(8px);
  }
  .ets-footer__btn--secondary:hover {
    background: var(--ft-white-12);
    color: var(--ft-white);
    border-color: var(--ft-white-30);
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(11,37,69,.28);
  }
  .ets-footer__btn--secondary:active { transform: translateY(-1px) scale(.97); }

  /* Ripple */
  .ets-ft-ripple {
    position: absolute;
    border-radius: 50%;
    pointer-events: none;
    background: rgba(255,255,255,.28);
    transform: scale(0);
    animation: ft-ripple 0.55s var(--ft-ease) forwards;
  }
  @keyframes ft-ripple {
    to { transform: scale(1); opacity: 0; }
  }

  .ets-footer__btn svg {
    width: 15px;
    height: 15px;
    fill: currentColor;
    flex-shrink: 0;
  }

  /* ============================================================
     BOTTOM BAR
  ============================================================ */
  .ets-footer__bottom {
    position: relative;
    z-index: 1;
    border-top: 1px solid var(--ft-border);
    background: rgba(7, 26, 51, 0.55);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
  }

  .ets-footer__bottom-inner {
    max-width: 1440px;
    margin: 0 auto;
    padding: 20px 6vw;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px 24px;
  }

  .ets-footer__copy {
    font-size: 12.5px;
    color: var(--ft-white-55);
  }
  .ets-footer__copy strong {
    color: var(--ft-white-80);
    font-weight: 500;
  }

  .ets-footer__legal {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
  }
  .ets-footer__legal-link {
    font-size: 12px;
    color: var(--ft-white-30);
    text-decoration: none;
    padding: 2px 4px;
    border-radius: 3px;
    transition: color 0.25s var(--ft-ease), background 0.25s var(--ft-ease);
  }
  .ets-footer__legal-link:hover {
    color: var(--ft-white-80);
    background: var(--ft-white-08);
  }
  .ets-footer__legal-sep {
    color: var(--ft-white-30);
    font-size: 11px;
  }

  .ets-footer__credit {
    font-size: 12px;
    color: var(--ft-white-30);
    white-space: nowrap;
  }
  .ets-footer__credit span {
    color: var(--ft-gold);
    font-weight: 500;
  }

  /* ============================================================
     SCROLL REVEAL — initial state (JS adds .ft-visible)
  ============================================================ */
  .ft-reveal {
    opacity: 0;
    transform: translateY(28px);
    transition:
      opacity 0.7s var(--ft-ease-out),
      transform 0.7s var(--ft-ease-out);
  }
  .ft-reveal.ft-visible {
    opacity: 1;
    transform: translateY(0);
  }

  /* Stagger delays */
  .ft-reveal:nth-child(1) { transition-delay: 0.05s; }
  .ft-reveal:nth-child(2) { transition-delay: 0.13s; }
  .ft-reveal:nth-child(3) { transition-delay: 0.21s; }
  .ft-reveal:nth-child(4) { transition-delay: 0.29s; }

  /* ============================================================
     RESPONSIVE
  ============================================================ */

  /* Laptop */
  @media (max-width: 1200px) {
    .ets-footer__body {
      grid-template-columns: 1.2fr 1fr 1fr 1.1fr;
      gap: 40px 32px;
    }
  }

  /* Tablet */
  @media (max-width: 860px) {
    .ets-footer__body {
      grid-template-columns: 1fr 1fr;
      gap: 40px 32px;
      padding: 56px 5vw 44px;
    }
    .ets-footer__bottom-inner {
      flex-direction: column;
      align-items: flex-start;
      gap: 10px;
    }
  }

  /* Mobile */
  @media (max-width: 540px) {
    .ets-footer__body {
      grid-template-columns: 1fr;
      gap: 40px;
      padding: 48px 6vw 36px;
    }
    .ets-footer__tagline { max-width: 100%; }
    .ets-footer__cta-group { flex-direction: row; }
    .ets-footer__btn { flex: 1; }
    .ets-footer__credit { white-space: normal; }
  }

  /* Reduced motion */
  @media (prefers-reduced-motion: reduce) {
    .ft-reveal,
    .ets-footer__link,
    .ets-footer__social-link,
    .ets-footer__service-item,
    .ets-footer__btn {
      animation: none !important;
      transition: none !important;
    }
    .ft-reveal { opacity: 1; transform: none; }
  }
  
</style>

<!-- ================================================================
     FOOTER MARKUP
================================================================ -->
<footer class="ets-footer" id="ets-footer" role="contentinfo" aria-label="Site footer">

  <!-- Gold accent line at the very top -->
  <div class="ets-footer__accent" aria-hidden="true"></div>

  <!-- Main 4-column grid -->
  <div class="ets-footer__body">

    <!-- ── COL 1 · BRAND ─────────────────────────────────────── -->
    <div class="ets-footer__brand ft-reveal" aria-label="Company information">

      <a href="index.html" class="ets-footer__logo-wrap" aria-label="Eswar Techno Solutions — Home">
        <img src="images/logo.png" alt="Eswar Techno Solutions logo" class="ets-footer__logo">
        <div class="ets-footer__company-name">
          Eswar Techno Solutions
          <span>Excellence in Tech &amp; Packaging</span>
        </div>
      </a>

      <p class="ets-footer__tagline">
        Delivering innovative Technology Solutions and Industrial Packaging with reliability, quality, and excellence.
      </p>

      <div class="ets-footer__divider" aria-hidden="true"></div>

      <!-- Social icons -->
      <nav class="ets-footer__social" aria-label="Social media links">

        <!-- Facebook -->
        <a href="#" class="ets-footer__social-link" aria-label="Follow us on Facebook" rel="noopener noreferrer" target="_blank">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 12A10 10 0 1 0 10.44 21.93v-7.01H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.77-3.89 1.09 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.77l-.44 2.93h-2.33v7.01A10 10 0 0 0 22 12Z"/></svg>
        </a>

        <!-- Instagram -->
        <a href="#" class="ets-footer__social-link" aria-label="Follow us on Instagram" rel="noopener noreferrer" target="_blank">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.163c3.2 0 3.584.012 4.85.07 1.17.054 1.97.24 2.43.403a4.9 4.9 0 0 1 1.77 1.153 4.9 4.9 0 0 1 1.153 1.77c.163.46.349 1.26.403 2.43.058 1.266.07 1.65.07 4.85s-.012 3.584-.07 4.85c-.054 1.17-.24 1.97-.403 2.43a4.9 4.9 0 0 1-1.153 1.77 4.9 4.9 0 0 1-1.77 1.153c-.46.163-1.26.349-2.43.403-1.266.058-1.65.07-4.85.07s-3.584-.012-4.85-.07c-1.17-.054-1.97-.24-2.43-.403a4.9 4.9 0 0 1-1.77-1.153A4.9 4.9 0 0 1 1.567 19.28c-.163-.46-.349-1.26-.403-2.43C1.107 15.584 1.095 15.2 1.095 12s.012-3.584.07-4.85c.054-1.17.24-1.97.403-2.43A4.9 4.9 0 0 1 2.72 2.95a4.9 4.9 0 0 1 1.77-1.153c.46-.163 1.26-.349 2.43-.403C8.416 2.175 8.8 2.163 12 2.163ZM12 0C8.74 0 8.333.015 7.053.072 5.775.13 4.905.333 4.14.63a6.9 6.9 0 0 0-2.494 1.623A6.9 6.9 0 0 0 .023 4.747C-.274 5.512-.477 6.382-.535 7.66-.592 8.94-.607 9.347-.607 12.607s.015 3.667.072 4.947c.058 1.277.261 2.147.558 2.912a6.9 6.9 0 0 0 1.623 2.494 6.9 6.9 0 0 0 2.494 1.623c.765.297 1.635.5 2.912.558C8.333 24.199 8.74 24.214 12 24.214s3.667-.015 4.947-.072c1.277-.058 2.147-.261 2.912-.558a6.9 6.9 0 0 0 2.494-1.623 6.9 6.9 0 0 0 1.623-2.494c.297-.765.5-1.635.558-2.912.057-1.28.072-1.687.072-4.947s-.015-3.667-.072-4.947c-.058-1.277-.261-2.147-.558-2.912a6.9 6.9 0 0 0-1.623-2.494A6.9 6.9 0 0 0 19.859.63C19.094.333 18.224.13 16.947.072 15.667.015 15.26 0 12 0Zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324ZM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881Z"/></svg>
        </a>

        <!-- LinkedIn -->
        <a href="#" class="ets-footer__social-link" aria-label="Connect on LinkedIn" rel="noopener noreferrer" target="_blank">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.024-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286ZM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065Zm1.782 13.019H3.555V9h3.564v11.452ZM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003Z"/></svg>
        </a>

        <!-- YouTube -->
        <a href="#" class="ets-footer__social-link" aria-label="Subscribe on YouTube" rel="noopener noreferrer" target="_blank">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814ZM9.545 15.568V8.432L15.818 12l-6.273 3.568Z"/></svg>
        </a>

        <!-- WhatsApp -->
        <a href="https://wa.me/919876543210" class="ets-footer__social-link ets-footer__social-link--wa" aria-label="Chat on WhatsApp" rel="noopener noreferrer" target="_blank">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
        </a>

      </nav>
    </div><!-- /col 1 -->

    <!-- ── COL 2 · QUICK LINKS ───────────────────────────────── -->
    <div class="ft-reveal" aria-label="Quick navigation links">
      <h3 class="ets-footer__col-title">Quick Links</h3>
      <ul class="ets-footer__links" role="list">
        <li><a href="index.html"        class="ets-footer__link">Home</a></li>
        <li><a href="about.html"        class="ets-footer__link">About Us</a></li>
        <li><a href="serviceindex.html" class="ets-footer__link">Services</a></li>
        <!--<li class="sub"><a href="services/techservice.html"  class="ets-footer__link">Technology Solutions</a></li>
        <li class="sub"><a href="services/packservice.html"  class="ets-footer__link">Packaging Solutions</a></li>-->
        <li><a href="products.html"      class="ets-footer__link">products</a></li>
        <li><a href="careers.html"      class="ets-footer__link">Careers</a></li>
        <li><a href="contact.html"      class="ets-footer__link">Contact</a></li>
      </ul>
    </div><!-- /col 2 -->

    <!-- ── COL 3 · OUR SERVICES ─────────────────────────────── 
    <div class="ft-reveal" aria-label="Our services">
      <h3 class="ets-footer__col-title">Our Services</h3>
      <ul class="ets-footer__services" role="list" aria-label="Service categories">
        <li>
          <a href="services/techservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            Website Development
          </a>
        </li>
        <li>
          <a href="services/techservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            Software Development
          </a>
        </li>
        <li>
          <a href="services/techservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            AI Solutions
          </a>
        </li>
        <li>
          <a href="services/techservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            GPS Tracking
          </a>
        </li>
        <li>
          <a href="services/packservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            VCI Packaging
          </a>
        </li>
        <li>
          <a href="services/packservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            Corrugated Boxes
          </a>
        </li>
        <li>
          <a href="services/packservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            Bubble Wrap
          </a>
        </li>
        <li>
          <a href="services/packservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            Honeycomb Packaging
          </a>
        </li>
        <li>
          <a href="services/packservice.html" class="ets-footer__service-item">
            <span class="ets-footer__service-dot" aria-hidden="true"></span>
            Industrial Packaging
          </a>
        </li>
      </ul>
    </div>/col 3 -->

    <!-- ── COL 4 · CONTACT ──────────────────────────────────── -->
    <div class="ft-reveal" aria-label="Contact information">
      <h3 class="ets-footer__col-title">Get in Touch</h3>

      <ul class="ets-footer__contact-list" role="list">

        <!-- Address -->
        <li class="ets-footer__contact-item">
          <div class="ets-footer__contact-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5S10.62 6.5 12 6.5s2.5 1.12 2.5 2.5S13.38 11.5 12 11.5z"/></svg>
          </div>
          <div class="ets-footer__contact-text">
            <span class="ets-footer__contact-label">Address</span>
            <span class="ets-footer__contact-value">
              #42, Industrial Area, Phase II,<br>
              Bengaluru, Karnataka 560 058
            </span>
          </div>
        </li>

        <!-- Phone -->
        <li class="ets-footer__contact-item">
          <div class="ets-footer__contact-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02L6.62 10.79z"/></svg>
          </div>
          <div class="ets-footer__contact-text">
            <span class="ets-footer__contact-label">Phone</span>
            <a href="tel:+919876543210" class="ets-footer__contact-value">+91 98765 43210</a>
          </div>
        </li>

        <!-- Email -->
        <li class="ets-footer__contact-item">
          <div class="ets-footer__contact-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>
          </div>
          <div class="ets-footer__contact-text">
            <span class="ets-footer__contact-label">Email</span>
            <a href="mailto:info@eswartechno.com" class="ets-footer__contact-value">info@eswartechno.com</a>
          </div>
        </li>

        <!-- Working Hours -->
        <li class="ets-footer__contact-item">
          <div class="ets-footer__contact-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67V7z"/></svg>
          </div>
          <div class="ets-footer__contact-text">
            <span class="ets-footer__contact-label">Working Hours</span>
            <span class="ets-footer__contact-value">
              Mon – Sat: 9:00 AM – 6:00 PM<br>
              Sunday: Closed
            </span>
          </div>
        </li>

      </ul>

      <!-- CTA Buttons -->
      <div class="ets-footer__cta-group">
        <a href="contact.html" class="ets-footer__btn ets-footer__btn--primary" aria-label="Get a quote from Eswar Techno Solutions">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
          Get a Quote
        </a>
        <a href="https://maps.google.com/?q=Eswar+Techno+Solutions+Bengaluru" class="ets-footer__btn ets-footer__btn--secondary" target="_blank" rel="noopener noreferrer" aria-label="Open location in Google Maps">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5S10.62 6.5 12 6.5s2.5 1.12 2.5 2.5S13.38 11.5 12 11.5z"/></svg>
          View on Maps
        </a>
      </div>

    </div><!-- /col 4 -->

  </div><!-- /body -->

  <!-- ── BOTTOM BAR ─────────────────────────────────────────── -->
  <div class="ets-footer__bottom">
    <div class="ets-footer__bottom-inner">

      <p class="ets-footer__copy">
        &copy; <span id="ets-year"></span> <strong>Eswar Techno Solutions.</strong>&nbsp; All Rights Reserved.
      </p>

      <nav class="ets-footer__legal" aria-label="Legal links">
        <a href="privacy.html"  class="ets-footer__legal-link">Privacy Policy</a>
        <span class="ets-footer__legal-sep" aria-hidden="true">·</span>
        <a href="terms.html"    class="ets-footer__legal-link">Terms &amp; Conditions</a>
      </nav>

      <p class="ets-footer__credit">
        Designed &amp; Built by <span>Eswar Techno Solutions</span>
      </p>

    </div>
  </div>

</footer>

<!-- ================================================================
     JAVASCRIPT
================================================================ -->
<script>
(function () {
  'use strict';

  /* ── 1. Auto-update copyright year ─────────────────────────── */
  var yearEl = document.getElementById('ets-year');
  if (yearEl) yearEl.textContent = new Date().getFullYear();

  /* ── 2. Scroll-reveal with IntersectionObserver ─────────────── */
  var revealEls = document.querySelectorAll('.ft-reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('ft-visible');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    revealEls.forEach(function (el) { io.observe(el); });
  } else {
    /* Fallback: show all immediately if IO not supported */
    revealEls.forEach(function (el) { el.classList.add('ft-visible'); });
  }

  /* ── 3. Button ripple effect ─────────────────────────────────── */
  function attachRipple(btn) {
    btn.addEventListener('click', function (e) {
      var rect = btn.getBoundingClientRect();
      var size = Math.max(rect.width, rect.height) * 1.8;
      var ripple = document.createElement('span');
      ripple.className = 'ets-ft-ripple';
      ripple.style.width  = size + 'px';
      ripple.style.height = size + 'px';
      ripple.style.left   = (e.clientX - rect.left - size / 2) + 'px';
      ripple.style.top    = (e.clientY - rect.top  - size / 2) + 'px';
      btn.appendChild(ripple);
      ripple.addEventListener('animationend', function () { ripple.remove(); });
    });
  }
  document.querySelectorAll('.ets-footer__btn').forEach(attachRipple);

  /* ── 4. Active page highlight in Quick Links ─────────────────── */
  (function setActiveFooterLink() {
    var path = window.location.pathname;
    var page = path.substring(path.lastIndexOf('/') + 1) || 'index.html';
    if (!page || page === '/') page = 'index.html';

    document.querySelectorAll('.ets-footer__link').forEach(function (link) {
      var href = link.getAttribute('href') || '';
      var hrefPage = href.substring(href.lastIndexOf('/') + 1);
      if (hrefPage === page) {
        link.classList.add('is-current');
      }
    });
  })();

})();
</script>   
</body>
</html>
    <!-- PASTE COMPLETE FOOTER CODE HERE -->


    <!-- ============================================
         COMPLETE FOOTER CODE END
         ============================================ -->

    </body>
    </html>
    <?php
}

// ============================================================================
// PAGE: ADMIN LOGIN
// ============================================================================
function show_login_page() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        
        try {
            $stmt = get_db()->prepare("SELECT id, email, password FROM admins WHERE email = ?");
            $stmt->execute([$email]);
            $admin = $stmt->fetch();
            
            if ($admin && password_verify($password, $admin['password'])) {
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_email'] = $admin['email'];
                header('Location: ?page=admin');
                exit;
            } else {
                $error = 'Invalid email or password';
            }
        } catch (Exception $e) {
            $error = 'Login error';
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login | Eswar Techno Solutions</title>
        <style>
            body { margin: 0; font-family: 'Manrope', sans-serif; background: linear-gradient(135deg, #0A1B33, #061224); min-height: 100vh; display: flex; align-items: center; justify-content: center; }
            .login-card { background: rgba(255,255,255,0.95); border-radius: 16px; padding: 48px; max-width: 400px; width: 100%; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
            .login-card h2 { margin: 0 0 10px; color: #0A1B33; font-size: 28px; }
            .login-card p { margin: 0 0 30px; color: #5B6472; font-size: 14px; }
            .field { margin-bottom: 20px; }
            .field label { display: block; font-size: 13px; font-weight: 700; color: #0A1B33; margin-bottom: 8px; }
            .field input { width: 100%; padding: 12px 16px; border: 1.5px solid #EAEFF6; border-radius: 10px; font-family: inherit; font-size: 14px; }
            .field input:focus { outline: none; border-color: #D4AF37; background: #FFFFFF; }
            .error { color: #D8483E; font-size: 13px; padding: 12px; background: rgba(216,72,62,0.1); border-radius: 8px; margin-bottom: 20px; }
            button { width: 100%; padding: 14px; background: linear-gradient(120deg, #D4AF37, #E4C766); color: #0A1B33; border: none; border-radius: 999px; font-weight: 700; font-size: 15px; cursor: pointer; transition: all 0.3s; }
            button:hover { transform: translateY(-2px); box-shadow: 0 10px 30px rgba(212,175,55,0.35); }
            .back-link { text-align: center; margin-top: 20px; }
            .back-link a { color: #0A1B33; text-decoration: none; font-size: 14px; font-weight: 700; }
        </style>
    </head>
    <body>
    <div class="login-card">
        <h2>Admin Login</h2>
        <p>Manage quote requests and submissions</p>
        <?php if (isset($error)): ?>
            <div class="error"><?php echo e($error); ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required value="<?php echo e($_POST['email'] ?? ''); ?>">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit">Login</button>
        </form>
        <div class="back-link">
            <a href="?page=form">← Back to Form</a>
        </div>
    </div>
    </body>
    </html>
    <?php
}

// ============================================================================
// PAGE: ADMIN DASHBOARD
// ============================================================================
function show_admin_dashboard() {
    $page_num = $_GET['page_num'] ?? 1;
    $status = $_GET['status'] ?? 'all';
    $page_num = max(1, (int)$page_num);
    $per_page = 20;
    $offset = ($page_num - 1) * $per_page;
    
    $quotes = get_quotes($per_page, $offset, $status);
    $total = get_quote_count();
    $total_pages = ceil($total / $per_page);
    
    $stats = [
        'new' => 0,
        'in_review' => 0,
        'quoted' => 0,
        'contacted' => 0,
        'won' => 0,
        'lost' => 0,
    ];
    
    try {
        $result = get_db()->query("SELECT status, COUNT(*) as count FROM quote_requests GROUP BY status")->fetchAll();
        foreach ($result as $row) {
            $key = strtolower(str_replace(' ', '_', $row['status']));
            if (isset($stats[$key])) $stats[$key] = $row['count'];
        }
    } catch (Exception $e) {}
    
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Dashboard | Eswar Techno Solutions</title>
        <style>
            * { box-sizing: border-box; margin: 0; padding: 0; }
            body { font-family: 'Manrope', sans-serif; background: #F5F7FB; color: #0A1B33; }
            .navbar { background: linear-gradient(135deg, #0A1B33, #123061); color: white; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
            .navbar a { color: white; text-decoration: none; font-weight: 700; margin-left: 20px; cursor: pointer; transition: color 0.3s; }
            .navbar a:hover { color: #D4AF37; }
            .container { max-width: 1200px; margin: 0 auto; padding: 32px 24px; }
            h1 { font-size: 32px; margin-bottom: 32px; }
            .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 32px; }
            .stat-card { background: white; padding: 24px; border-radius: 16px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); text-align: center; }
            .stat-card .number { font-size: 32px; font-weight: 700; color: #D4AF37; margin-bottom: 8px; }
            .stat-card .label { font-size: 14px; color: #5B6472; }
            .controls { display: flex; gap: 12px; margin-bottom: 24px; flex-wrap: wrap; }
            .controls select, .controls button { padding: 10px 16px; border: 1px solid #EAEFF6; border-radius: 8px; font-family: inherit; cursor: pointer; transition: all 0.3s; }
            .controls button { background: #D4AF37; color: #0A1B33; border: none; font-weight: 700; }
            .controls button:hover { background: #E4C766; }
            .table-wrap { background: white; border-radius: 16px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); overflow: hidden; }
            table { width: 100%; border-collapse: collapse; }
            th { background: #F4F6F9; padding: 16px; text-align: left; font-weight: 700; font-size: 13px; letter-spacing: 0.5px; text-transform: uppercase; color: #5B6472; border-bottom: 1px solid #EAEFF6; }
            td { padding: 16px; border-bottom: 1px solid #EAEFF6; }
            tr:hover { background: #FAFBFC; }
            .status { display: inline-block; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
            .status.new { background: #F7ECC9; color: #D4AF37; }
            .status.in-review { background: #E3F2FD; color: #1976D2; }
            .status.quoted { background: #E8F5E9; color: #388E3C; }
            .status.won { background: #C8E6C9; color: #1B5E20; }
            .status.lost { background: #FFEBEE; color: #C62828; }
            .actions { display: flex; gap: 8px; }
            .btn-small { padding: 6px 12px; border: none; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; transition: all 0.3s; text-decoration: none; display: inline-block; }
            .btn-view { background: #D4AF37; color: #0A1B33; }
            .btn-view:hover { background: #E4C766; }
            .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 32px; }
            .pagination a, .pagination span { padding: 8px 12px; border: 1px solid #EAEFF6; border-radius: 6px; text-decoration: none; color: #0A1B33; font-weight: 700; }
            .pagination a:hover, .pagination .active { background: #D4AF37; color: white; border-color: #D4AF37; }
            .empty { text-align: center; padding: 48px 24px; color: #5B6472; }
            @media (max-width: 768px) { .stats { grid-template-columns: 1fr; } .controls { flex-direction: column; } table { font-size: 12px; } th, td { padding: 12px; } }
        </style>
    </head>
    <body>

    <div class="navbar">
        <div><strong>📊 Quote Dashboard</strong></div>
        <div>
            <a href="?page=admin">Dashboard</a>
            <a href="?page=export">📥 Export</a>
            <a href="?page=settings">⚙️ Settings</a>
            <a href="?page=logout">🚪 Logout</a>
        </div>
    </div>

    <div class="container">
        <h1>Quote Requests</h1>

        <div class="stats">
            <div class="stat-card">
                <div class="number"><?php echo $total; ?></div>
                <div class="label">Total Requests</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $stats['new']; ?></div>
                <div class="label">New</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $stats['in_review']; ?></div>
                <div class="label">In Review</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $stats['quoted']; ?></div>
                <div class="label">Quoted</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $stats['won']; ?></div>
                <div class="label">Won</div>
            </div>
            <div class="stat-card">
                <div class="number"><?php echo $stats['lost']; ?></div>
                <div class="label">Lost</div>
            </div>
        </div>

        <div class="controls">
            <select onchange="window.location='?page=admin&status=' + this.value;">
                <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Status</option>
                <option value="New" <?php echo $status === 'New' ? 'selected' : ''; ?>>New</option>
                <option value="In Review" <?php echo $status === 'In Review' ? 'selected' : ''; ?>>In Review</option>
                <option value="Quoted" <?php echo $status === 'Quoted' ? 'selected' : ''; ?>>Quoted</option>
                <option value="Contacted" <?php echo $status === 'Contacted' ? 'selected' : ''; ?>>Contacted</option>
                <option value="Won" <?php echo $status === 'Won' ? 'selected' : ''; ?>>Won</option>
                <option value="Lost" <?php echo $status === 'Lost' ? 'selected' : ''; ?>>Lost</option>
            </select>
            <a href="?page=export" class="btn-small" style="background: #D4AF37; color: #0A1B33; border: none; border-radius: 6px; padding: 10px 16px; text-decoration: none;">📥 Export CSV</a>
        </div>

        <div class="table-wrap">
            <?php if (!empty($quotes)): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Quote ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Product</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quotes as $quote): ?>
                            <tr>
                                <td><strong><?php echo e($quote['quote_id']); ?></strong></td>
                                <td><?php echo e($quote['full_name']); ?></td>
                                <td><?php echo e($quote['email']); ?></td>
                                <td><?php echo e(ucfirst($quote['product_category'])); ?></td>
                                <td><span class="status <?php echo strtolower($quote['status']); ?>"><?php echo e($quote['status']); ?></span></td>
                                <td><?php echo format_date($quote['submission_date']); ?></td>
                                <td><a href="?page=quote-detail&id=<?php echo $quote['id']; ?>" class="btn-small btn-view">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty">
                    <p>No quote requests found.</p>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page_num > 1): ?>
                    <a href="?page=admin&page_num=1">First</a>
                    <a href="?page=admin&page_num=<?php echo $page_num - 1; ?>">← Prev</a>
                <?php endif; ?>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <<?php echo ($i === $page_num) ? 'span class="active"' : 'a href="?page=admin&page_num=' . $i . '"'; ?>><?php echo $i; ?></<?php echo ($i === $page_num) ? 'span' : 'a'; ?>>
                <?php endfor; ?>
                <?php if ($page_num < $total_pages): ?>
                    <a href="?page=admin&page_num=<?php echo $page_num + 1; ?>">Next →</a>
                    <a href="?page=admin&page_num=<?php echo $total_pages; ?>">Last</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    </body>
    </html>
    <?php
}

// ============================================================================
// PAGE: QUOTE DETAIL
// ============================================================================
function show_quote_detail() {
    $id = $_GET['id'] ?? 0;
    $quote = get_quote_by_id((int)$id);
    
    if (!$quote) {
        echo "<h2>Quote not found</h2>";
        exit;
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status'])) {
        update_quote_status($id, $_POST['status']);
        header('Location: ?page=quote-detail&id=' . $id);
        exit;
    }
    
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Quote Detail | Eswar Techno Solutions</title>
        <style>
            * { box-sizing: border-box; }
            body { font-family: 'Manrope', sans-serif; background: #F5F7FB; color: #0A1B33; margin: 0; }
            .navbar { background: #0A1B33; color: white; padding: 16px 24px; }
            .navbar a { color: white; text-decoration: none; font-weight: 700; }
            .container { max-width: 900px; margin: 0 auto; padding: 32px 24px; }
            .back-link { margin-bottom: 24px; }
            .back-link a { color: #D4AF37; text-decoration: none; font-weight: 700; }
            .card { background: white; border-radius: 16px; padding: 32px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); margin-bottom: 24px; }
            .card h2 { margin-top: 0; margin-bottom: 24px; font-size: 24px; }
            .field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-bottom: 24px; }
            .field-row.full { grid-template-columns: 1fr; }
            .field-group { }
            .field-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #5B6472; margin-bottom: 8px; }
            .field-value { font-size: 16px; color: #0A1B33; }
            .status-select { padding: 10px 16px; border: 1px solid #EAEFF6; border-radius: 8px; font-family: inherit; font-size: 14px; }
            .btn { padding: 12px 24px; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; margin-right: 12px; }
            .btn-primary { background: #D4AF37; color: #0A1B33; }
            .btn-secondary { background: #EAEFF6; color: #0A1B33; }
            .files-list { list-style: none; padding-left: 0; }
            .files-list li { padding: 12px; background: #F4F6F9; border-radius: 8px; margin-bottom: 8px; font-size: 14px; }
            @media (max-width: 768px) { .field-row { grid-template-columns: 1fr; } }
        </style>
    </head>
    <body>

    <div class="navbar">
        <a href="?page=admin">← Back to Dashboard</a>
    </div>

    <div class="container">
        <h1><?php echo e($quote['quote_id']); ?></h1>

        <div class="card">
            <h2>Personal Information</h2>
            <div class="field-row">
                <div class="field-group">
                    <div class="field-label">Full Name</div>
                    <div class="field-value"><?php echo e($quote['full_name']); ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Company</div>
                    <div class="field-value"><?php echo e($quote['company_name'] ?? '—'); ?></div>
                </div>
            </div>
            <div class="field-row">
                <div class="field-group">
                    <div class="field-label">Email</div>
                    <div class="field-value"><a href="mailto:<?php echo e($quote['email']); ?>"><?php echo e($quote['email']); ?></a></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Phone</div>
                    <div class="field-value"><?php echo e($quote['phone']); ?></div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Location & Business</h2>
            <div class="field-row">
                <div class="field-group">
                    <div class="field-label">Country</div>
                    <div class="field-value"><?php echo e($quote['country']); ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">State</div>
                    <div class="field-value"><?php echo e($quote['state']); ?></div>
                </div>
            </div>
            <div class="field-row">
                <div class="field-group">
                    <div class="field-label">City</div>
                    <div class="field-value"><?php echo e($quote['city']); ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Industry</div>
                    <div class="field-value"><?php echo e($quote['industry'] ?? '—'); ?></div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Project Details</h2>
            <div class="field-row full">
                <div class="field-group">
                    <div class="field-label">Product Category</div>
                    <div class="field-value"><?php echo e(ucfirst($quote['product_category'])); ?></div>
                </div>
            </div>
            <div class="field-row">
                <div class="field-group">
                    <div class="field-label">Technology Product</div>
                    <div class="field-value"><?php echo e($quote['technology_product'] ?? '—'); ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Packaging Product</div>
                    <div class="field-value"><?php echo e($quote['packaging_product'] ?? '—'); ?></div>
                </div>
            </div>
            <div class="field-row full">
                <div class="field-group">
                    <div class="field-label">Project Description</div>
                    <div class="field-value" style="white-space: pre-wrap; line-height: 1.6;"><?php echo e($quote['project_description']); ?></div>
                </div>
            </div>
            <div class="field-row">
                <div class="field-group">
                    <div class="field-label">Estimated Budget</div>
                    <div class="field-value"><?php echo e($quote['estimated_budget'] ?? '—'); ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Submitted Date</div>
                    <div class="field-value"><?php echo format_date($quote['submission_date']) . ' at ' . format_time($quote['submission_time']); ?></div>
                </div>
            </div>
            <?php if (!empty($quote['reference_files'])): ?>
                <div class="field-row full">
                    <div class="field-group">
                        <div class="field-label">Reference Files</div>
                        <ul class="files-list">
                            <?php foreach (explode(',', $quote['reference_files']) as $file): ?>
                                <li><?php echo e(trim($file)); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Status Management</h2>
            <form method="POST" style="display: flex; gap: 12px; align-items: center;">
                <select name="status" class="status-select">
                    <option value="New" <?php echo $quote['status'] === 'New' ? 'selected' : ''; ?>>New</option>
                    <option value="In Review" <?php echo $quote['status'] === 'In Review' ? 'selected' : ''; ?>>In Review</option>
                    <option value="Quoted" <?php echo $quote['status'] === 'Quoted' ? 'selected' : ''; ?>>Quoted</option>
                    <option value="Contacted" <?php echo $quote['status'] === 'Contacted' ? 'selected' : ''; ?>>Contacted</option>
                    <option value="Won" <?php echo $quote['status'] === 'Won' ? 'selected' : ''; ?>>Won</option>
                    <option value="Lost" <?php echo $quote['status'] === 'Lost' ? 'selected' : ''; ?>>Lost</option>
                </select>
                <button type="submit" class="btn btn-primary">Update Status</button>
            </form>
        </div>
    </div>

    </body>
    </html>
    <?php
}

// ============================================================================
// PAGE: EXPORT
// ============================================================================
function handle_export() {
    $format = $_GET['format'] ?? 'csv';
    
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="quotes_' . date('Y-m-d_His') . '.csv"');
        
        $quotes = get_quotes(10000, 0);
        
        echo "Quote ID,Name,Email,Phone,Company,Country,State,City,Industry,Product,Technology,Packaging,Budget,Status,Date\n";
        
        foreach ($quotes as $quote) {
            echo '"' . str_replace('"', '""', $quote['quote_id']) . '",' .
                 '"' . str_replace('"', '""', $quote['full_name']) . '",' .
                 '"' . str_replace('"', '""', $quote['email']) . '",' .
                 '"' . str_replace('"', '""', $quote['phone']) . '",' .
                 '"' . str_replace('"', '""', $quote['company_name'] ?? '') . '",' .
                 '"' . str_replace('"', '""', $quote['country']) . '",' .
                 '"' . str_replace('"', '""', $quote['state']) . '",' .
                 '"' . str_replace('"', '""', $quote['city']) . '",' .
                 '"' . str_replace('"', '""', $quote['industry'] ?? '') . '",' .
                 '"' . str_replace('"', '""', ucfirst($quote['product_category'])) . '",' .
                 '"' . str_replace('"', '""', $quote['technology_product'] ?? '') . '",' .
                 '"' . str_replace('"', '""', $quote['packaging_product'] ?? '') . '",' .
                 '"' . str_replace('"', '""', $quote['estimated_budget'] ?? '') . '",' .
                 '"' . str_replace('"', '""', $quote['status']) . '",' .
                 '"' . format_date($quote['submission_date']) . '"' . "\n";
        }
    }
    
    exit;
}

// ============================================================================
// PAGE: SETTINGS
// ============================================================================
function show_settings_page() {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Settings | Eswar Techno Solutions</title>
        <style>
            body { font-family: 'Manrope', sans-serif; background: #F5F7FB; color: #0A1B33; margin: 0; }
            .navbar { background: #0A1B33; color: white; padding: 16px 24px; }
            .navbar a { color: white; text-decoration: none; font-weight: 700; margin-left: 20px; }
            .container { max-width: 900px; margin: 0 auto; padding: 32px 24px; }
            .card { background: white; border-radius: 16px; padding: 32px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); margin-bottom: 24px; }
            .card h2 { margin-top: 0; margin-bottom: 24px; }
            .setting-group { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-bottom: 24px; }
            .setting-group.full { grid-template-columns: 1fr; }
            .field-group { }
            .field-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #5B6472; margin-bottom: 8px; }
            input, textarea { width: 100%; padding: 12px 16px; border: 1px solid #EAEFF6; border-radius: 8px; font-family: inherit; font-size: 14px; }
            input:focus, textarea:focus { outline: none; border-color: #D4AF37; background: #FAFBFC; }
            .btn { padding: 12px 24px; background: #D4AF37; color: #0A1B33; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; margin-top: 12px; }
            .btn:hover { background: #E4C766; }
            .test-btn { background: #0A1B33; color: white; margin-left: 12px; }
            .test-btn:hover { background: #123061; }
            .success { color: #1F9D6C; padding: 12px; background: #E8F5E9; border-radius: 8px; margin-top: 12px; display: none; }
            .info-box { background: #E3F2FD; border-left: 4px solid #1976D2; padding: 16px; border-radius: 8px; margin-bottom: 24px; font-size: 14px; line-height: 1.6; }
            @media (max-width: 768px) { .setting-group { grid-template-columns: 1fr; } }
        </style>
    </head>
    <body>

    <div class="navbar">
        <a href="?page=admin">← Dashboard</a>
        <a href="?page=logout">🚪 Logout</a>
    </div>

    <div class="container">
        <h1>Settings</h1>

        <div class="card">
            <h2>Email Configuration</h2>
            <div class="info-box">
                Update your SMTP settings in the <strong>configuration section</strong> at the top of getquote.php file. After updating, test below to verify. New quote requests are notified to <strong><?php echo e(QUOTE_NOTIFICATION_ADDRESS); ?></strong>.
            </div>
            <div class="setting-group full">
                <div class="field-group">
                    <div class="field-label">Test Email</div>
                    <div>
                        <input type="email" id="test-email" placeholder="Enter email to send test message" value="<?php echo e($_SESSION['admin_email'] ?? ''); ?>">
                        <button class="btn test-btn" onclick="sendTestEmail()">Send Test Email</button>
                        <div id="test-result" class="success"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Database Settings</h2>
            <div class="info-box">
                Database configuration is in the <strong>configuration section</strong> of getquote.php. To reset the database entirely, run <code>?setup=1</code> again.
            </div>
            <div class="setting-group">
                <div class="field-group">
                    <div class="field-label">Total Quotes</div>
                    <div style="padding: 12px; background: #F4F6F9; border-radius: 8px;"><?php echo get_quote_count(); ?></div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>System Information</h2>
            <div class="setting-group">
                <div class="field-group">
                    <div class="field-label">PHP Version</div>
                    <div style="padding: 12px;"><?php echo phpversion(); ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Server</div>
                    <div style="padding: 12px;"><?php echo $_SERVER['SERVER_SOFTWARE']; ?></div>
                </div>
            </div>
        </div>
    </div>

    <script>
    function sendTestEmail() {
        const email = document.getElementById('test-email').value;
        if (!email) { alert('Enter an email address'); return; }
        fetch('?page=settings&action=test-email', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'email=' + encodeURIComponent(email) })
            .then(r => r.text())
            .then(text => {
                const result = document.getElementById('test-result');
                result.textContent = text.includes('success') ? '✓ Test email sent successfully!' : '✗ Failed to send test email';
                result.style.display = 'block';
            });
    }
    </script>

    </body>
    </html>
    <?php 

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'test-email') {
        $email = $_POST['email'] ?? '';
        if (send_test_email($email)) {
            echo 'success';
        } else {
            echo 'failed';
        }
        exit;
    }
}