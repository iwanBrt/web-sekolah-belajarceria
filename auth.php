<?php
session_start(); // Mulai session untuk menangani status login

// Sertakan file koneksi database
// Pastikan file conect_db.php berada di direktori yang sama atau sesuaikan path-nya
require_once 'conect_db.php'; 

$error_message = '';
$success_message = '';

// --- PENANGANAN POST REQUEST ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // --- PROSES LOGIN ---
    if (isset($_POST['login'])) {
        $email = trim($_POST['email']);
        $password = trim($_POST['password']);

        if (empty($email) || empty($password)) {
            $error_message = "Email dan password tidak boleh kosong.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Format email tidak valid.";
        } else {
            // Siapkan statement untuk mencegah SQL Injection
            $stmt = $conn->prepare("SELECT id, nama, email, password, role, kelas FROM users WHERE email = ?");
            if ($stmt === false) {
                // Catat error ke log server di lingkungan produksi
                error_log("MySQLi prepare failed (login): (" . $conn->errno . ") " . $conn->error);
                $error_message = "Terjadi kesalahan pada sistem. Silakan coba lagi nanti.";
            } else {
                $stmt->bind_param("s", $email);
                if (!$stmt->execute()) {
                     error_log("MySQLi execute failed (login): (" . $stmt->errno . ") " . $stmt->error);
                     $error_message = "Terjadi kesalahan saat memproses login. Silakan coba lagi nanti.";
                } else {
                    $result = $stmt->get_result();

                    if ($result->num_rows === 1) {
                        $user = $result->fetch_assoc();
                        if (password_verify($password, $user['password'])) {
                            // Login berhasil
                            $_SESSION['user_id'] = $user['id'];
                            $_SESSION['user_nama'] = $user['nama'];
                            $_SESSION['user_email'] = $user['email'];
                            $_SESSION['user_role'] = $user['role'];
                            $_SESSION['user_kelas'] = $user['kelas'];
                            $_SESSION['logged_in_timestamp'] = time(); 

                            // Redirect ke dashboard yang sesuai
                            if ($user['role'] === 'guru') {
                                header("Location: dashboard_guru.php"); 
                                exit();
                            } elseif ($user['role'] === 'siswa') {
                                header("Location: dashboard_siswa.php"); 
                                exit();
                            } else {
                                $error_message = "Role pengguna tidak diketahui.";
                            }
                        } else {
                            $error_message = "Password salah.";
                        }
                    } else {
                        $error_message = "Email tidak terdaftar.";
                    }
                }
                $stmt->close();
            }
        }
    }
    // --- PROSES REGISTRASI ---
    elseif (isset($_POST['register'])) {
        $nama = trim($_POST['nama']);
        $email_reg = trim($_POST['email_reg']);
        $password_reg = trim($_POST['password_reg']); 
        $role = $_POST['role'];
        $kelas = $_POST['kelas'];

        if (empty($nama) || empty($email_reg) || empty($password_reg) || empty($role) || empty($kelas)) {
            $error_message = "Semua field registrasi wajib diisi.";
        } elseif (!filter_var($email_reg, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Format email untuk registrasi tidak valid.";
        } elseif (strlen($password_reg) < 6) {
            $error_message = "Password minimal harus 6 karakter.";
        } elseif (!in_array($role, ['siswa', 'guru'])) {
            $error_message = "Role yang dipilih tidak valid.";
        } elseif (!in_array($kelas, ['1', '2', '3'])) {
            $error_message = "Kelas yang dipilih tidak valid.";
        } else {
            $stmt_check = $conn->prepare("SELECT id FROM users WHERE email = ?");
            if ($stmt_check === false) {
                error_log("MySQLi prepare failed (check email): (" . $conn->errno . ") " . $conn->error);
                $error_message = "Terjadi kesalahan pada sistem. Silakan coba lagi nanti.";
            } else {
                $stmt_check->bind_param("s", $email_reg);
                if (!$stmt_check->execute()) {
                    error_log("MySQLi execute failed (check email): (" . $stmt_check->errno . ") " . $stmt_check->error);
                    $error_message = "Terjadi kesalahan saat memeriksa email. Silakan coba lagi nanti.";
                } else {
                    $result_check = $stmt_check->get_result();
                    if ($result_check->num_rows > 0) {
                        $error_message = "Email sudah terdaftar. Silakan gunakan email lain atau login.";
                    } else {
                        $hashed_password = password_hash($password_reg, PASSWORD_DEFAULT);
                        if ($hashed_password === false) {
                             error_log("Password hashing failed.");
                             $error_message = "Terjadi kesalahan sistem saat memproses password.";
                        } else {
                            $stmt_insert = $conn->prepare("INSERT INTO users (nama, email, password, role, kelas, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                            if ($stmt_insert === false) {
                                error_log("MySQLi prepare failed (insert user): (" . $conn->errno . ") " . $conn->error);
                                $error_message = "Terjadi kesalahan pada sistem. Silakan coba lagi nanti.";
                            } else {
                                $stmt_insert->bind_param("sssss", $nama, $email_reg, $hashed_password, $role, $kelas);
                                if ($stmt_insert->execute()) {
                                    $success_message = "Registrasi berhasil! Silakan login dengan akun Anda.";
                                } else {
                                    error_log("MySQLi execute failed (insert user): (" . $stmt_insert->errno . ") " . $stmt_insert->error);
                                    $error_message = "Registrasi gagal. Terjadi kesalahan saat menyimpan data.";
                                }
                                $stmt_insert->close();
                            }
                        }
                    }
                }
                $stmt_check->close();
            }
        }
    }
}
// $conn->close(); // Koneksi akan ditutup otomatis oleh PHP di akhir skrip.
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login & Registrasi - Belajar Ceria SD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Perbaikan: Pindahkan skrip Lucide ke <head> dan pastikan URL benar -->
    <script src="https://cdn.jsdelivr.net/npm/lucide-static@latest/dist/lucide.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f0f9ff; /* sky-50 */
        }
        .auth-card {
            background-color: white;
            border-radius: 1rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        .form-input {
            border-radius: 0.5rem;
            border: 1px solid #cbd5e1; /* slate-300 */
            transition: border-color 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
        }
        .form-input:focus {
            border-color: #8b5cf6; /* violet-500 */
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.2);
            outline: none;
        }
        .btn-submit {
            background-image: linear-gradient(to right, #8b5cf6 0%, #ec4899 51%, #8b5cf6 100%); /* violet-500 to pink-500 */
            background-size: 200% auto;
            transition: 0.5s;
            color: white;
            border-radius: 0.5rem;
        }
        .btn-submit:hover {
            background-position: right center;
        }
        .tab-button {
            transition: color 0.3s ease, border-color 0.3s ease;
        }
        .tab-button.active {
            color: #8b5cf6; /* violet-500 */
            border-bottom-color: #8b5cf6;
            font-weight: 600;
        }
        .tab-button:not(.active):hover {
            color: #a78bfa; /* violet-400 */
        }
    </style>
</head>
<body class="antialiased flex items-center justify-center min-h-screen p-4">

    <div class="auth-card w-full max-w-lg p-6 sm:p-10">
        <div class="text-center mb-8">
            <a href="landing.html" class="inline-flex items-center space-x-2 text-2xl sm:text-3xl font-extrabold tracking-tight mb-2">
                <i data-lucide="sparkles" class="w-8 h-8 text-pink-500"></i>
                <span class="text-transparent bg-clip-text bg-gradient-to-r from-pink-500 to-purple-600">BelajarCeria</span>
            </a>
            <p class="text-slate-500 text-sm">Masuk atau Daftar untuk memulai petualangan belajarmu!</p>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg relative mb-6" role="alert">
                <span class="block sm:inline"><?php echo htmlspecialchars($error_message); ?></span>
            </div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg relative mb-6" role="alert">
                <span class="block sm:inline"><?php echo htmlspecialchars($success_message); ?></span>
            </div>
        <?php endif; ?>

        <div class="mb-6 flex border-b border-slate-200">
            <button id="loginTab" class="tab-button flex-1 py-3 text-slate-600 border-b-2 border-transparent">Login</button>
            <button id="registerTab" class="tab-button flex-1 py-3 text-slate-600 border-b-2 border-transparent">Register</button>
        </div>

        <!-- Login Form -->
        <form id="loginForm" method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="space-y-6">
            <div>
                <label for="email_login" class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i data-lucide="mail" class="w-5 h-5 text-slate-400"></i>
                    </div>
                    <input type="email" name="email" id="email_login" required class="form-input w-full py-2.5 pl-10 pr-3" placeholder="kamu@contoh.com" value="<?php echo (isset($_POST['login']) && isset($_POST['email'])) ? htmlspecialchars($_POST['email']) : ''; ?>">
                </div>
            </div>
            <div>
                <label for="password_login" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                 <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i data-lucide="lock" class="w-5 h-5 text-slate-400"></i>
                    </div>
                    <input type="password" name="password" id="password_login" required class="form-input w-full py-2.5 pl-10 pr-3" placeholder="Password Rahasia">
                </div>
            </div>
            <div>
                <button type="submit" name="login" class="btn-submit w-full font-semibold py-3 text-sm shadow-md hover:shadow-lg transition-shadow duration-300">
                    Login Sekarang
                </button>
            </div>
        </form>

        <!-- Register Form -->
        <form id="registerForm" method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="space-y-5 hidden">
            <div>
                <label for="nama_reg" class="block text-sm font-medium text-slate-700 mb-1">Nama Lengkap</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i data-lucide="user" class="w-5 h-5 text-slate-400"></i>
                    </div>
                    <input type="text" name="nama" id="nama_reg" required class="form-input w-full py-2.5 pl-10 pr-3" placeholder="Nama Kamu" value="<?php echo (isset($_POST['register']) && isset($_POST['nama'])) ? htmlspecialchars($_POST['nama']) : ''; ?>">
                </div>
            </div>
            <div>
                <label for="email_reg" class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                <div class="relative">
                     <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i data-lucide="mail" class="w-5 h-5 text-slate-400"></i>
                    </div>
                    <input type="email" name="email_reg" id="email_reg" required class="form-input w-full py-2.5 pl-10 pr-3" placeholder="email@kamu.com" value="<?php echo (isset($_POST['register']) && isset($_POST['email_reg'])) ? htmlspecialchars($_POST['email_reg']) : ''; ?>">
                </div>
            </div>
            <div>
                <label for="password_reg" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i data-lucide="lock" class="w-5 h-5 text-slate-400"></i>
                    </div>
                    <input type="password" name="password_reg" id="password_reg" required class="form-input w-full py-2.5 pl-10 pr-3" placeholder="Buat Password Kuat">
                </div>
            </div>
             <div>
                <label for="role_reg" class="block text-sm font-medium text-slate-700 mb-1">Daftar sebagai</label>
                <select name="role" id="role_reg" required class="form-input w-full py-2.5 px-3 appearance-none">
                    <option value="siswa" <?php echo (isset($_POST['register']) && isset($_POST['role']) && $_POST['role'] == 'siswa') ? 'selected' : ''; ?>>Siswa</option>
                    <option value="guru" <?php echo (isset($_POST['register']) && isset($_POST['role']) && $_POST['role'] == 'guru') ? 'selected' : ''; ?>>Guru</option>
                </select>
            </div>
            <div id="kelas_field_reg">
                <label for="kelas_reg" class="block text-sm font-medium text-slate-700 mb-1">Pilih Kelas (jika Siswa/Wali Kelas)</label>
                <select name="kelas" id="kelas_reg" class="form-input w-full py-2.5 px-3 appearance-none">
                    <option value="1" <?php echo (isset($_POST['register']) && isset($_POST['kelas']) && $_POST['kelas'] == '1') ? 'selected' : ''; ?>>Kelas 1</option>
                    <option value="2" <?php echo (isset($_POST['register']) && isset($_POST['kelas']) && $_POST['kelas'] == '2') ? 'selected' : ''; ?>>Kelas 2</option>
                    <option value="3" <?php echo (isset($_POST['register']) && isset($_POST['kelas']) && $_POST['kelas'] == '3') ? 'selected' : ''; ?>>Kelas 3</option>
                </select>
            </div>
            <div>
                <button type="submit" name="register" class="btn-submit w-full font-semibold py-3 text-sm shadow-md hover:shadow-lg transition-shadow duration-300">
                    Buat Akun Baru
                </button>
            </div>
        </form>
        
        <p class="text-center text-xs text-slate-500 mt-8">
            Dengan melanjutkan, Anda menyetujui <a href="#" class="text-purple-600 hover:underline">Ketentuan Layanan</a> dan <a href="#" class="text-purple-600 hover:underline">Kebijakan Privasi</a> kami.
        </p>
    </div>

    <script>
        // Panggil lucide.createIcons() setelah DOM sepenuhnya dimuat
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            } else {
                console.error('Lucide library not loaded.');
            }

            const loginTabButton = document.getElementById('loginTab');
            const registerTabButton = document.getElementById('registerTab');
            const loginFormElement = document.getElementById('loginForm');
            const registerFormElement = document.getElementById('registerForm');
            
            function setActiveTab(tabToShow) {
                if (!loginFormElement || !registerFormElement || !loginTabButton || !registerTabButton) {
                    console.error('Tab or form elements not found.');
                    return;
                }

                if (tabToShow === 'login') {
                    loginFormElement.classList.remove('hidden');
                    registerFormElement.classList.add('hidden');
                    loginTabButton.classList.add('active');
                    registerTabButton.classList.remove('active');
                } else if (tabToShow === 'register') {
                    registerFormElement.classList.remove('hidden');
                    loginFormElement.classList.add('hidden');
                    registerTabButton.classList.add('active');
                    loginTabButton.classList.remove('active');
                }
            }

            if (loginTabButton && registerTabButton) {
                loginTabButton.addEventListener('click', () => setActiveTab('login'));
                registerTabButton.addEventListener('click', () => setActiveTab('register'));
            }

            // Logika untuk menentukan tab aktif berdasarkan kondisi PHP
            <?php
            if (isset($_POST['register']) && (empty($success_message) || !empty($error_message))) {
                // Jika submit berasal dari form register DAN (registrasi belum sukses ATAU ada error di form register)
                echo "setActiveTab('register');";
            } else {
                // Default ke login tab, atau jika login gagal, atau jika registrasi sukses (maka arahkan ke login)
                echo "setActiveTab('login');";
            }
            ?>
        });
    </script>
</body>
</html>
