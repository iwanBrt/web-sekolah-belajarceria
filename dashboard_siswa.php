<?php

session_start();

require_once 'conect_db.php'; // Sertakan file koneksi database

// Cek apakah pengguna sudah login dan memiliki peran sebagai siswa
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'siswa') {
    header("Location: auth.php");
    exit();
}

$siswa_id = $_SESSION['user_id'];
$nama_siswa = $_SESSION['user_nama']; // Nama lengkap dari session
$kelas_siswa = $_SESSION['user_kelas'];
$user_email = $_SESSION['user_email'];

$error_message = '';
$success_message = '';
$info_message = ''; // Tambahkan untuk pesan info

// --- AWAL PERBAIKAN: Pindahkan pengecekan dan pembuatan kolom ke sini ---
// Cek dan buat kolom 'foto_profil_url' jika belum ada
$check_col_foto_sql = "SHOW COLUMNS FROM users LIKE 'foto_profil_url'";
$result_check_foto = $conn->query($check_col_foto_sql);
if ($result_check_foto && $result_check_foto->num_rows == 0) {
    $alter_foto_sql = "ALTER TABLE users ADD COLUMN foto_profil_url VARCHAR(255) DEFAULT NULL AFTER kelas";
    if (!$conn->query($alter_foto_sql)) {
        error_log("Gagal menambahkan kolom foto_profil_url: " . $conn->error);
    }
}

// Cek dan buat kolom 'nama_panggilan' jika belum ada
$check_col_np_sql = "SHOW COLUMNS FROM users LIKE 'nama_panggilan'";
$result_check_np = $conn->query($check_col_np_sql);
if ($result_check_np && $result_check_np->num_rows == 0) {
    $alter_np_sql = "ALTER TABLE users ADD COLUMN nama_panggilan VARCHAR(50) DEFAULT NULL AFTER nama";
    if (!$conn->query($alter_np_sql)) {
        error_log("Gagal menambahkan kolom nama_panggilan: " . $conn->error);
    }
}
// --- AKHIR PERBAIKAN ---

// Ambil data profil tambahan siswa (nama panggilan, foto profil)
$profile_data = null;
$stmt_profile = $conn->prepare("SELECT nama, nama_panggilan, foto_profil_url FROM users WHERE id = ?");
if($stmt_profile){
    $stmt_profile->bind_param("i", $siswa_id);
    $stmt_profile->execute();
    $result_profile = $stmt_profile->get_result();
    if($result_profile->num_rows === 1){
        $profile_data = $result_profile->fetch_assoc();
        if ($profile_data['nama'] !== $nama_siswa) {
            $nama_siswa = $profile_data['nama'];
            $_SESSION['user_nama'] = $profile_data['nama'];
        }
    }
    $stmt_profile->close();
} else {
    error_log("Gagal menyiapkan statement ambil profil: " . $conn->error);
}

if(isset($_SESSION['flash_success'])){
    $success_message = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if(isset($_SESSION['flash_error'])){
    $error_message = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}
if(isset($_SESSION['flash_info'])){
    $info_message = $_SESSION['flash_info'];
    unset($_SESSION['flash_info']);
}

if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_unset();
    session_destroy();
    header("Location: auth.php");
    exit();
}

if (isset($_POST['selesaikan_materi']) && isset($_POST['material_id'])) {
    $material_id_selesai = intval($_POST['material_id']);
    
    $stmt_cek_progres = $conn->prepare("SELECT id FROM student_progress WHERE student_id = ? AND material_id = ?");
    if ($stmt_cek_progres) {
        $stmt_cek_progres->bind_param("ii", $siswa_id, $material_id_selesai);
        $stmt_cek_progres->execute();
        $result_cek_progres = $stmt_cek_progres->get_result();
        if ($result_cek_progres->num_rows > 0) {
            $stmt_update_progres = $conn->prepare("UPDATE student_progress SET status = 'selesai', completed_at = NOW() WHERE student_id = ? AND material_id = ?");
            if ($stmt_update_progres) {
                $stmt_update_progres->bind_param("ii", $siswa_id, $material_id_selesai);
                if ($stmt_update_progres->execute()) {
                    $_SESSION['flash_success'] = "Materi berhasil ditandai selesai!";
                } else {
                    $_SESSION['flash_error'] = "Gagal memperbarui progres materi.";
                }
                $stmt_update_progres->close();
            } else {
                $_SESSION['flash_error'] = "Gagal menyiapkan statement update progres.";
            }
        } else {
            $stmt_insert_progres = $conn->prepare("INSERT INTO student_progress (student_id, material_id, status, completed_at, last_accessed_at) VALUES (?, ?, 'selesai', NOW(), NOW())");
            if ($stmt_insert_progres) {
                $stmt_insert_progres->bind_param("ii", $siswa_id, $material_id_selesai);
                if ($stmt_insert_progres->execute()) {
                    $_SESSION['flash_success'] = "Materi berhasil ditandai selesai!";
                } else {
                    $_SESSION['flash_error'] = "Gagal menyimpan progres materi.";
                }
                $stmt_insert_progres->close();
            } else {
                $_SESSION['flash_error'] = "Gagal menyiapkan statement insert progres.";
            }
        }
        $stmt_cek_progres->close();
    } else {
        $_SESSION['flash_error'] = "Gagal menyiapkan statement cek progres.";
    }
    header("Location: dashboard_siswa.php?page=lihat_materi");
    exit();
}

if (isset($_POST['submit_tugas_siswa']) && isset($_POST['assignment_id'])) {
    $assignment_id_submit = intval($_POST['assignment_id']);
    $submission_text = isset($_POST['submission_text']) ? trim($_POST['submission_text']) : null;
    $stmt_cek_submit = $conn->prepare("SELECT id FROM assignment_submissions WHERE student_id = ? AND assignment_id = ?");
    if ($stmt_cek_submit) {
        $stmt_cek_submit->bind_param("ii", $siswa_id, $assignment_id_submit);
        $stmt_cek_submit->execute();
        $result_cek_submit = $stmt_cek_submit->get_result();
        if ($result_cek_submit->num_rows > 0) {
            $_SESSION['flash_info'] = "Anda sudah pernah mengumpulkan tugas ini.";
        } else {
            $stmt_insert_submit = $conn->prepare("INSERT INTO assignment_submissions (student_id, assignment_id, submission_text, submitted_at) VALUES (?, ?, ?, NOW())");
            if ($stmt_insert_submit) {
                $stmt_insert_submit->bind_param("iis", $siswa_id, $assignment_id_submit, $submission_text);
                if ($stmt_insert_submit->execute()) {
                    $_SESSION['flash_success'] = "Tugas berhasil dikumpulkan!";
                } else {
                    $_SESSION['flash_error'] = "Gagal mengumpulkan tugas: " . $stmt_insert_submit->error;
                }
                $stmt_insert_submit->close();
            } else {
                $_SESSION['flash_error'] = "Gagal menyiapkan statement pengumpulan tugas.";
            }
        }
        $stmt_cek_submit->close();
    } else {
        $_SESSION['flash_error'] = "Gagal menyiapkan statement cek pengumpulan.";
    }
    header("Location: dashboard_siswa.php?page=tugas");
    exit();
}

// Logika untuk update profil siswa
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profil_siswa'])) {
    $nama_panggilan_baru = isset($_POST['nama_panggilan']) ? trim($_POST['nama_panggilan']) : ($profile_data['nama_panggilan'] ?? null);
    $nama_lengkap_baru = isset($_POST['nama_lengkap']) ? trim($_POST['nama_lengkap']) : $nama_siswa;
    $foto_profil_path_db = $profile_data['foto_profil_url'] ?? null;

    if (empty($nama_lengkap_baru)) {
        $error_message = "Nama Lengkap tidak boleh kosong.";
    } else {
        if (isset($_FILES['foto_profil_file']) && $_FILES['foto_profil_file']['error'] == 0) {
            $target_dir_profil = "uploads/profile_pictures/";
            if (!is_dir($target_dir_profil)) {
                if (!mkdir($target_dir_profil, 0777, true) && !is_dir($target_dir_profil)) {
                    $error_message .= " Gagal membuat direktori uploads/profile_pictures/. Pastikan direktori 'uploads' writable.";
                }
            }
            if (empty($error_message)) {
                $profile_pic_filename = uniqid("profile_".$siswa_id."_") . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($_FILES["foto_profil_file"]["name"]));
                $target_file_profil = $target_dir_profil . $profile_pic_filename;
                $imageFileType = strtolower(pathinfo($target_file_profil, PATHINFO_EXTENSION));
                $allowed_types = ['jpg', 'png', 'jpeg', 'gif'];
                $max_size = 2 * 1024 * 1024; // 2MB

                if (!in_array($imageFileType, $allowed_types)) {
                    $error_message .= " Maaf, hanya file JPG, JPEG, PNG & GIF yang diizinkan untuk foto profil.";
                } elseif ($_FILES["foto_profil_file"]["size"] > $max_size) {
                    $error_message .= " Maaf, ukuran file foto profil terlalu besar (maks 2MB).";
                } else {
                    // Hapus foto profil lama jika ada dan berbeda dengan yang baru
                    if (!empty($profile_data['foto_profil_url']) && file_exists($profile_data['foto_profil_url']) && $profile_data['foto_profil_url'] !== $target_file_profil) {
                        unlink($profile_data['foto_profil_url']);
                    }

                    if (move_uploaded_file($_FILES["foto_profil_file"]["tmp_name"], $target_file_profil)) {
                        $foto_profil_path_db = $target_file_profil;
                    } else {
                        $error_message .= " Gagal mengunggah foto profil baru.";
                    }
                }
            }
        }

        if (empty($error_message)) {
            $stmt_update_profile = $conn->prepare("UPDATE users SET nama = ?, nama_panggilan = ?, foto_profil_url = ? WHERE id = ?");
            if ($stmt_update_profile) {
                $stmt_update_profile->bind_param("sssi", $nama_lengkap_baru, $nama_panggilan_baru, $foto_profil_path_db, $siswa_id);
                if ($stmt_update_profile->execute()) {
                    $_SESSION['flash_success'] = "Profil berhasil diperbarui!";
                    $_SESSION['user_nama'] = $nama_lengkap_baru; // Update nama di session
                    
                    // Re-fetch profile data to update $profile_data variable for immediate display
                    $stmt_profile_updated = $conn->prepare("SELECT nama, nama_panggilan, foto_profil_url FROM users WHERE id = ?");
                    if($stmt_profile_updated){
                        $stmt_profile_updated->bind_param("i", $siswa_id);
                        $stmt_profile_updated->execute();
                        $result_profile_updated = $stmt_profile_updated->get_result();
                        $profile_data = $result_profile_updated->fetch_assoc(); // Update $profile_data
                        $stmt_profile_updated->close();
                    }
                    $nama_siswa = $nama_lengkap_baru; // Update local variable as well

                } else {
                    $_SESSION['flash_error'] = "Gagal memperbarui profil: " . $stmt_update_profile->error;
                }
                $stmt_update_profile->close();
            } else {
                $_SESSION['flash_error'] = "Gagal menyiapkan statement update profil: " . $conn->error;
            }
        }
    }
    // Set page to profil to show messages and updated form/view
    $page = 'profil'; 
}


$page = isset($_GET['page']) ? $_GET['page'] : 'beranda';
$material_id_view = null;
$assignment_id_view = null;

if ($page === 'detail_materi' && isset($_GET['id'])) {
    $material_id_view = intval($_GET['id']);
}
if ($page === 'detail_tugas' && isset($_GET['id'])) {
    $assignment_id_view = intval($_GET['id']);
}


// Ambil progres siswa
$progress_siswa = [];
$stmt_progres = $conn->prepare("SELECT material_id, status FROM student_progress WHERE student_id = ?");
if($stmt_progres){
    $stmt_progres->bind_param("i", $siswa_id);
    $stmt_progres->execute();
    $result_progres = $stmt_progres->get_result();
    while ($row_progres = $result_progres->fetch_assoc()) {
        $progress_siswa[$row_progres['material_id']] = $row_progres['status'];
    }
    $stmt_progres->close();
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Siswa - Belajar Ceria SD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide-static@latest/dist/lucide.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f9ff; /* sky-50 */ }
        .top-navbar { background-color: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1); z-index: 50; }
        .sidebar { background-color: #22c55e; /* green-500 */ min-height: calc(100vh - 4rem); margin-top: 4rem; }
        .sidebar-link { transition: background-color 0.2s ease-in-out, color 0.2s ease-in-out; }
        .sidebar-link:hover { background-color: #16a34a; /* green-600 */ color: #dcfce7; /* green-100 */ }
        .sidebar-link.active { background-color: #15803d; /* green-700 */ color: #ffffff; font-weight: 600; }
        .content-card { background-color: white; border-radius: 0.75rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06); }
        .btn { padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; transition: background-color 0.2s; display: inline-flex; align-items: center; }
        .btn-primary { background-color: #22c55e; color: white; }
        .btn-primary:hover { background-color: #16a34a; }
        .btn-secondary { background-color: #f97316; color: white; }
        .btn-secondary:hover { background-color: #ea580c; }
        .btn-info { background-color: #3b82f6; color: white; }
        .btn-info:hover { background-color: #2563eb; }
        .material-item.locked { opacity: 0.6; cursor: not-allowed; }
        .material-item.completed { border-left: 4px solid #22c55e; }
        .item-card { border: 1px solid #e5e7eb; border-radius: 0.5rem; padding: 1rem; margin-bottom: 1rem; background-color: #f9fafb; }
        .item-card:hover { box-shadow: 0 1px 3px 0 rgba(0,0,0,0.1), 0 1px 2px 0 rgba(0,0,0,0.06); }
        .form-input, .form-textarea { width: 100%; border-radius: 0.375rem; border: 1px solid #d1d5db; padding: 0.5rem 0.75rem; }
        .form-input:focus, .form-textarea:focus { outline: 2px solid transparent; outline-offset: 2px; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.3); }
        .profile-img-preview { width: 100px; height: 100px; border-radius: 50%; object-fit: cover; border: 2px solid #e5e7eb; margin-bottom: 1rem; }
        .profile-card {
            background: linear-gradient(135deg, #86efac, #a5b4fc);
            color: #1e3a8a;
        }
        .main-content-area { margin-top: 4rem; /* Height of top-navbar */ }
    </style>
</head>
<body class="flex flex-col">

    <!-- Top Navbar -->
    <nav class="top-navbar fixed w-full h-16 flex items-center justify-between px-6 bg-white">
        <div class="flex items-center space-x-3">
            <img src="logo.png" alt="Logo Sekolah" class="h-10 w-10">
            <span class="text-xl font-bold text-green-600">Belajar Ceria SD - Dashboard Siswa</span>
        </div>
        <div class="flex items-center space-x-4">
            <span class="text-sm text-slate-600 hidden sm:block">Halo, <?php echo htmlspecialchars(($profile_data && !empty($profile_data['nama_panggilan'])) ? $profile_data['nama_panggilan'] : $nama_siswa); ?>!</span>
            <a href="dashboard_siswa.php?action=logout" class="btn bg-red-500 hover:bg-red-600 text-white text-xs py-2 px-3">
                <i data-lucide="log-out" class="w-4 h-4 mr-1"></i>Logout
            </a>
        </div>
    </nav>

    <div class="flex flex-1">
        <!-- Sidebar -->
        <aside class="sidebar w-64 text-white p-6 space-y-6 fixed top-0 left-0 h-full shadow-lg overflow-y-auto">
            <div class="text-center mb-8 pt-16"> <!-- Padding top to clear navbar -->
                <!-- Placeholder for logo or title if needed inside sidebar top, currently empty to respect navbar -->
            </div>
            <div class="text-center border-t border-b border-green-400 py-4">
                <?php
                // Default placeholder if no photo, using first letter of name
                $foto_profil_sidebar = ($profile_data && !empty($profile_data['foto_profil_url']) && file_exists($profile_data['foto_profil_url'])) ? htmlspecialchars($profile_data['foto_profil_url']) : 'https://placehold.co/100x100/A7F3D0/14532D?text=' . strtoupper(substr($nama_siswa, 0, 1));
                ?>
                <img src="<?php echo $foto_profil_sidebar; ?>" alt="Foto Profil" class="w-16 h-16 mx-auto mb-2 rounded-full object-cover border-2 border-green-200">
                <h2 class="text-lg font-semibold"><?php echo htmlspecialchars(($profile_data && !empty($profile_data['nama_panggilan'])) ? $profile_data['nama_panggilan'] : $nama_siswa); ?></h2>
                <p class="text-sm text-green-100">Siswa Kelas <?php echo htmlspecialchars($kelas_siswa); ?></p>
            </div>

            <nav class="space-y-2">
                <a href="dashboard_siswa.php?page=beranda" class="sidebar-link flex items-center space-x-3 px-4 py-2.5 rounded-lg <?php echo ($page === 'beranda') ? 'active' : ''; ?>">
                    <i data-lucide="home" class="w-5 h-5"></i>
                    <span>Beranda</span>
                </a>
                <a href="dashboard_siswa.php?page=lihat_materi" class="sidebar-link flex items-center space-x-3 px-4 py-2.5 rounded-lg <?php echo ($page === 'lihat_materi' || $page === 'detail_materi') ? 'active' : ''; ?>">
                    <i data-lucide="book-open-check" class="w-5 h-5"></i>
                    <span>Lihat Materi</span>
                </a>
                <a href="dashboard_siswa.php?page=kuis" class="sidebar-link flex items-center space-x-3 px-4 py-2.5 rounded-lg <?php echo ($page === 'kuis') ? 'active' : ''; ?>">
                    <i data-lucide="file-question" class="w-5 h-5"></i>
                    <span>Kuis dari Guru</span>
                </a>
                <a href="dashboard_siswa.php?page=tugas" class="sidebar-link flex items-center space-x-3 px-4 py-2.5 rounded-lg <?php echo ($page === 'tugas' || $page === 'detail_tugas') ? 'active' : ''; ?>">
                    <i data-lucide="clipboard-check" class="w-5 h-5"></i>
                    <span>Tugas dari Guru</span>
                </a>
                <a href="dashboard_siswa.php?page=notifikasi" class="sidebar-link flex items-center space-x-3 px-4 py-2.5 rounded-lg <?php echo ($page === 'notifikasi') ? 'active' : ''; ?>">
                    <i data-lucide="bell" class="w-5 h-5"></i>
                    <span>Notifikasi</span>
                </a>
                 <a href="dashboard_siswa.php?page=profil" class="sidebar-link flex items-center space-x-3 px-4 py-2.5 rounded-lg <?php echo ($page === 'profil') ? 'active' : ''; ?>">
                    <i data-lucide="user-cog" class="w-5 h-5"></i>
                    <span>Profil Saya</span>
                </a>
            </nav>
            <!-- Tombol logout di sidebar dihilangkan karena sudah ada di top navbar -->
        </aside>

        <!-- Main Content Area -->
        <main class="ml-64 flex-1 p-6 md:p-8 overflow-y-auto main-content-area">
            <?php if (!empty($success_message)): ?>
                <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-md shadow-md" role="alert">
                    <p class="font-bold">Sukses</p>
                    <p><?php echo htmlspecialchars($success_message); ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($error_message)): ?>
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-md shadow-md" role="alert">
                    <p class="font-bold">Error</p>
                    <p><?php echo htmlspecialchars($error_message); ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($info_message)): ?>
                <div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-6 rounded-md shadow-md" role="alert">
                    <p><?php echo htmlspecialchars($info_message); ?></p>
                </div>
            <?php endif; ?>

            <div class="content-card p-6">
                <?php
                switch ($page) {
                    case 'lihat_materi':
                        echo '<h1 class="text-2xl font-semibold text-slate-800 mb-6">Materi Pelajaran Kelas ' . htmlspecialchars($kelas_siswa) . '</h1>';
                        $kategori_materi = ['Matematika', 'IPA', 'Bahasa Indonesia', 'Lainnya'];
                        $ada_materi_ditampilkan = false;
                        foreach ($kategori_materi as $kategori) {
                            $stmt_materi_siswa = $conn->prepare("SELECT id, title, description, category FROM materials WHERE class_target = ? AND category = ? AND is_active = TRUE ORDER BY material_order ASC, created_at ASC");
                            if ($stmt_materi_siswa) {
                                $stmt_materi_siswa->bind_param("ss", $kelas_siswa, $kategori);
                                $stmt_materi_siswa->execute();
                                $result_materi_siswa = $stmt_materi_siswa->get_result();
                                if ($result_materi_siswa->num_rows > 0) {
                                    echo '<h2 class="text-xl font-semibold text-green-600 mt-6 mb-3">' . htmlspecialchars($kategori) . '</h2>';
                                    echo '<div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">';
                                    $materi_sebelumnya_selesai = true; // Asumsi materi pertama selalu terbuka, atau logika progres lebih kompleks jika diperlukan
                                    while ($materi = $result_materi_siswa->fetch_assoc()) {
                                        $status_materi_ini = isset($progress_siswa[$materi['id']]) ? $progress_siswa[$materi['id']] : 'belum_dimulai';
                                        $is_locked = !$materi_sebelumnya_selesai; // Kunci jika materi sebelumnya belum selesai
                                        $is_completed = ($status_materi_ini === 'selesai');

                                        echo '<div class="material-item border p-4 rounded-lg shadow-sm hover:shadow-md transition-shadow ' . ($is_locked ? 'locked bg-slate-50' : 'bg-white') . ($is_completed ? ' completed' : '') . '">';
                                        echo '<h3 class="text-lg font-semibold text-slate-700 mb-1">' . htmlspecialchars($materi['title']) . '</h3>';
                                        echo '<p class="text-sm text-slate-500 mb-3 truncate">' . htmlspecialchars(substr($materi['description'], 0, 70)) . '...</p>';
                                        if ($is_locked) {
                                            echo '<button disabled class="btn w-full bg-slate-300 text-slate-500 cursor-not-allowed"><i data-lucide="lock" class="w-4 h-4 mr-2"></i>Terkunci</button>';
                                        } else {
                                            echo '<a href="dashboard_siswa.php?page=detail_materi&id=' . $materi['id'] . '" class="btn btn-primary w-full"><i data-lucide="eye" class="w-4 h-4 mr-2"></i>Lihat Materi</a>';
                                        }
                                        if ($is_completed) {
                                            echo '<p class="text-xs text-green-600 mt-2 text-center font-medium"><i data-lucide="check-circle" class="w-3 h-3 inline-block mr-1"></i>Selesai</p>';
                                        }
                                        echo '</div>';
                                        $materi_sebelumnya_selesai = $is_completed; // Update status untuk materi berikutnya
                                        $ada_materi_ditampilkan = true;
                                    }
                                    echo '</div>';
                                }
                                $stmt_materi_siswa->close();
                            }
                        }
                        if (!$ada_materi_ditampilkan) {
                                echo '<p class="text-slate-600 text-center py-10"><i data-lucide="folder-search" class="w-12 h-12 mx-auto text-slate-400 mb-3"></i>Belum ada materi yang tersedia untuk kelas Anda saat ini.</p>';
                        }
                        break;

                    case 'detail_materi':
                        if ($material_id_view) {
                            $stmt_detail = $conn->prepare("SELECT m.*, u.nama as nama_guru FROM materials m JOIN users u ON m.teacher_id = u.id WHERE m.id = ? AND m.class_target = ? AND m.is_active = TRUE");
                            if ($stmt_detail) {
                                $stmt_detail->bind_param("is", $material_id_view, $kelas_siswa);
                                $stmt_detail->execute();
                                $result_detail = $stmt_detail->get_result();
                                if ($materi = $result_detail->fetch_assoc()) {
                                    echo '<a href="dashboard_siswa.php?page=lihat_materi" class="btn btn-secondary mb-6"><i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>Kembali ke Daftar Materi</a>';
                                    echo '<h1 class="text-3xl font-bold text-slate-800 mb-2">' . htmlspecialchars($materi['title']) . '</h1>';
                                    echo '<p class="text-sm text-slate-500 mb-1">Kategori: ' . htmlspecialchars($materi['category']) . '</p>';
                                    echo '<p class="text-sm text-slate-500 mb-4">Dibuat oleh: Guru ' . htmlspecialchars($materi['nama_guru']) . '</p>';

                                    if (!empty($materi['barcode_image_path']) && file_exists($materi['barcode_image_path'])) {
                                        echo '<div class="my-4 p-2 border rounded-md inline-block shadow-sm">';
                                        echo '<img src="' . htmlspecialchars($materi['barcode_image_path']) . '" alt="Kode Unik Materi" class="h-24 md:h-32 w-auto">';
                                        echo '<p class="text-xs text-center text-slate-500 mt-1">Kode Unik Materi</p>';
                                        echo '</div>';
                                    }
                                    
                                    echo '<div class="prose max-w-none mt-4 text-slate-700">' . nl2br(htmlspecialchars($materi['description'])) . '</div>';

                                    $stmt_files_materi = $conn->prepare("SELECT file_name, file_path, file_type FROM material_files WHERE material_id = ?");
                                    if ($stmt_files_materi) {
                                        $stmt_files_materi->bind_param("i", $material_id_view);
                                        $stmt_files_materi->execute();
                                        $result_files_materi = $stmt_files_materi->get_result();
                                        if ($result_files_materi->num_rows > 0) {
                                            echo '<h3 class="text-xl font-semibold text-slate-700 mt-8 mb-3">File Pendukung:</h3>';
                                            echo '<ul class="list-disc list-inside space-y-2">';
                                            while ($file = $result_files_materi->fetch_assoc()) {
                                                echo '<li><a href="' . htmlspecialchars($file['file_path']) . '" target="_blank" class="text-indigo-600 hover:text-indigo-800 hover:underline">' . htmlspecialchars($file['file_name']) . ' (' . strtoupper(pathinfo($file['file_name'], PATHINFO_EXTENSION)) . ')</a></li>';
                                            }
                                            echo '</ul>';
                                        }
                                        $stmt_files_materi->close();
                                    }

                                    $status_materi_ini = isset($progress_siswa[$materi['id']]) ? $progress_siswa[$materi['id']] : 'belum_dimulai';
                                    if ($status_materi_ini !== 'selesai') {
                                        echo '<form method="POST" action="dashboard_siswa.php" class="mt-8">';
                                        echo '<input type="hidden" name="material_id" value="' . $materi['id'] . '">';
                                        echo '<button type="submit" name="selesaikan_materi" class="btn btn-primary"><i data-lucide="check-square" class="w-5 h-5 mr-2"></i>Tandai Sudah Selesai</button>';
                                        echo '</form>';
                                    } else {
                                        echo '<p class="mt-8 text-green-600 font-semibold p-3 bg-green-50 rounded-md border border-green-200"><i data-lucide="party-popper" class="w-5 h-5 inline-block mr-2"></i>Selamat! Kamu sudah menyelesaikan materi ini.</p>';
                                    }

                                } else { echo '<p class="text-red-500">Materi tidak ditemukan atau tidak tersedia untuk kelas Anda.</p>'; }
                                $stmt_detail->close();
                            } else { echo '<p class="text-red-500">Gagal memuat detail materi.</p>'; }
                        } else { echo '<p class="text-red-500">ID Materi tidak valid.</p>'; }
                        break;

                    case 'kuis':
                        echo '<h1 class="text-2xl font-semibold text-slate-800 mb-6">Kuis dari Guru</h1>';
                        // PERBAIKAN DI SINI: Mengganti q.target_class menjadi q.class_target
                        $stmt_kuis_siswa = $conn->prepare("SELECT q.id, q.title, q.description, q.time_limit_minutes, u.nama as nama_guru
                                                             FROM quizzes q
                                                             JOIN users u ON q.teacher_id = u.id
                                                             WHERE q.status = 'aktif'
                                                             AND q.class_target = ? 
                                                             ORDER BY q.created_at DESC");
                        if ($stmt_kuis_siswa) {
                            $stmt_kuis_siswa->bind_param("s", $_SESSION['user_kelas']);
                            $stmt_kuis_siswa->execute();
                            $result_kuis_siswa = $stmt_kuis_siswa->get_result();
                            if ($result_kuis_siswa->num_rows > 0) {
                                echo '<div class="space-y-4">';
                                while($kuis = $result_kuis_siswa->fetch_assoc()){
                                    // Cek apakah siswa sudah pernah mengerjakan kuis ini
                                    $stmt_cek_attempt = $conn->prepare("SELECT id, score FROM quiz_attempts WHERE student_id = ? AND quiz_id = ?");
                                    $pernah_mengerjakan = false;
                                    $skor_sebelumnya = null;
                                    if($stmt_cek_attempt){
                                        $stmt_cek_attempt->bind_param("ii", $siswa_id, $kuis['id']);
                                        $stmt_cek_attempt->execute();
                                        $res_attempt = $stmt_cek_attempt->get_result();
                                        if($attempt_data_loop = $res_attempt->fetch_assoc()){ // Renamed to avoid conflict
                                            $pernah_mengerjakan = true;
                                            $skor_sebelumnya = $attempt_data_loop['score'];
                                        }
                                        $stmt_cek_attempt->close();
                                    }

                                    echo '<div class="item-card">';
                                    echo '<h3 class="text-lg font-semibold text-slate-700">' . htmlspecialchars($kuis['title']) . '</h3>';
                                    echo '<p class="text-xs text-slate-500 mb-1">Oleh: Guru ' . htmlspecialchars($kuis['nama_guru']) . '</p>';
                                    if($kuis['time_limit_minutes'] > 0){
                                        echo '<p class="text-xs text-slate-500 mb-2"><i data-lucide="clock" class="w-3 h-3 inline-block mr-1"></i>Batas Waktu: ' . htmlspecialchars($kuis['time_limit_minutes']) . ' menit</p>';
                                    }
                                    echo '<p class="text-sm text-slate-600 mb-3">' . nl2br(htmlspecialchars($kuis['description'])) . '</p>';
                                    
                                    if($pernah_mengerjakan){
                                        echo '<p class="text-sm font-semibold text-blue-600 mb-2">Anda sudah mengerjakan kuis ini. Skor Anda: '.htmlspecialchars(number_format($skor_sebelumnya,2)).'</p>';
                                        echo '<a href="kerjakan_kuis.php?quiz_id=' . $kuis['id'] . '&review=1" class="btn btn-secondary"><i data-lucide="eye" class="w-4 h-4 mr-2"></i>Lihat Hasil</a>';
                                    } else {
                                        echo '<a href="kerjakan_kuis.php?quiz_id=' . $kuis['id'] . '" class="btn btn-info"><i data-lucide="edit-3" class="w-4 h-4 mr-2"></i>Kerjakan Kuis</a>';
                                    }
                                    echo '</div>';
                                }
                                echo '</div>';
                            } else {
                                echo '<p class="text-slate-600 text-center py-10"><i data-lucide="file-text" class="w-12 h-12 mx-auto text-slate-400 mb-3"></i>Belum ada kuis yang aktif saat ini.</p>';
                            }
                            $stmt_kuis_siswa->close();
                        } else {
                            echo '<p class="text-red-500">Gagal memuat daftar kuis.</p>';
                        }
                        break;

                    case 'tugas':
                        echo '<h1 class="text-2xl font-semibold text-slate-800 mb-6">Tugas dari Guru</h1>';
                        $stmt_tugas_siswa = $conn->prepare("SELECT a.id, a.title, a.description, DATE_FORMAT(a.due_date, '%d %M %Y %H:%i') as deadline, a.google_drive_link, u.nama as nama_guru,
                                                                (SELECT COUNT(*) FROM assignment_submissions sub WHERE sub.assignment_id = a.id AND sub.student_id = ?) as sudah_submit
                                                                FROM assignments a
                                                                JOIN users u ON a.teacher_id = u.id
                                                                WHERE a.class_target = ?
                                                                ORDER BY a.due_date ASC, a.created_at DESC");
                        if ($stmt_tugas_siswa) {
                            $stmt_tugas_siswa->bind_param("is", $siswa_id, $kelas_siswa);
                            $stmt_tugas_siswa->execute();
                            $result_tugas_siswa = $stmt_tugas_siswa->get_result();
                            if ($result_tugas_siswa->num_rows > 0) {
                                echo '<div class="space-y-4">';
                                while($tugas = $result_tugas_siswa->fetch_assoc()){
                                    echo '<div class="item-card">';
                                    echo '<h3 class="text-lg font-semibold text-slate-700">' . htmlspecialchars($tugas['title']) . '</h3>';
                                    echo '<p class="text-xs text-slate-500 mb-1">Oleh: Guru ' . htmlspecialchars($tugas['nama_guru']) . '</p>';
                                    if($tugas['deadline']){
                                        echo '<p class="text-xs text-red-500 mb-2 font-medium"><i data-lucide="calendar-clock" class="w-3 h-3 inline-block mr-1"></i>Batas Waktu: ' . htmlspecialchars($tugas['deadline']) . '</p>';
                                    }
                                    echo '<p class="text-sm text-slate-600 mb-3">' . nl2br(htmlspecialchars($tugas['description'])) . '</p>';
                                    if ($tugas['sudah_submit'] > 0) {
                                        echo '<p class="text-sm font-semibold text-green-600 mb-2"><i data-lucide="check-circle" class="w-4 h-4 inline-block mr-1"></i>Anda sudah mengumpulkan tugas ini.</p>';
                                        // Tambahkan link ke detail tugas untuk melihat detail termasuk barcode jika ada
                                        echo '<a href="dashboard_siswa.php?page=detail_tugas&id=' . $tugas['id'] . '" class="btn btn-secondary"><i data-lucide="eye" class="w-4 h-4 mr-2"></i>Lihat Detail</a>';
                                    } else {
                                        echo '<a href="dashboard_siswa.php?page=detail_tugas&id=' . $tugas['id'] . '" class="btn btn-info"><i data-lucide="eye" class="w-4 h-4 mr-2"></i>Lihat Detail & Kumpulkan</a>';
                                    }
                                    echo '</div>';
                                }
                                echo '</div>';
                            } else {
                                echo '<p class="text-slate-600 text-center py-10"><i data-lucide="clipboard-x" class="w-12 h-12 mx-auto text-slate-400 mb-3"></i>Tidak ada tugas untuk kelas Anda saat ini.</p>';
                            }
                            $stmt_tugas_siswa->close();
                        } else {
                                echo '<p class="text-red-500">Gagal memuat daftar tugas.</p>';
                        }
                        break;
                    
                    case 'detail_tugas':
                        if ($assignment_id_view) {
                            // Ambil semua kolom dari assignments, termasuk barcode_image_path jika ada
                            $stmt_detail_tugas = $conn->prepare("SELECT a.*, u.nama as nama_guru FROM assignments a JOIN users u ON a.teacher_id = u.id WHERE a.id = ? AND a.class_target = ?");
                            if($stmt_detail_tugas){
                                $stmt_detail_tugas->bind_param("is", $assignment_id_view, $kelas_siswa);
                                $stmt_detail_tugas->execute();
                                $result_detail_tugas = $stmt_detail_tugas->get_result();
                                if($tugas = $result_detail_tugas->fetch_assoc()){
                                    echo '<a href="dashboard_siswa.php?page=tugas" class="btn btn-secondary mb-6"><i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>Kembali ke Daftar Tugas</a>';
                                    echo '<h1 class="text-3xl font-bold text-slate-800 mb-2">' . htmlspecialchars($tugas['title']) . '</h1>';
                                    echo '<p class="text-sm text-slate-500 mb-1">Oleh: Guru ' . htmlspecialchars($tugas['nama_guru']) . '</p>';
                                    if($tugas['due_date']){
                                        echo '<p class="text-sm text-red-500 mb-4 font-medium"><i data-lucide="calendar-clock" class="w-4 h-4 inline-block mr-1"></i>Batas Waktu: ' . htmlspecialchars(date('d M Y, H:i', strtotime($tugas['due_date']))) . '</p>';
                                    }

                                    // AWAL: Logika untuk menampilkan barcode tugas
                                    // Pastikan kolom 'barcode_image_path' ada di tabel 'assignments' Anda
                                    if (!empty($tugas['barcode_image_path']) && file_exists($tugas['barcode_image_path'])) {
                                        echo '<div class="my-4 p-2 border rounded-md inline-block shadow-sm">';
                                        echo '<img src="' . htmlspecialchars($tugas['barcode_image_path']) . '" alt="Kode Unik Tugas" class="h-24 md:h-32 w-auto">';
                                        echo '<p class="text-xs text-center text-slate-500 mt-1">Kode Unik Tugas</p>';
                                        echo '</div>';
                                    }
                                    // AKHIR: Logika untuk menampilkan barcode tugas

                                    echo '<div class="prose max-w-none mt-4 text-slate-700 mb-6">' . nl2br(htmlspecialchars($tugas['description'])) . '</div>';

                                    if(!empty($tugas['google_drive_link'])){
                                         echo '<p class="mb-4">Silakan kumpulkan tugas Anda melalui link berikut: <a href="' . htmlspecialchars($tugas['google_drive_link']) . '" target="_blank" class="text-indigo-600 hover:text-indigo-800 hover:underline">' . htmlspecialchars($tugas['google_drive_link']) . '</a></p>';
                                    }
                                    
                                    // Cek apakah sudah submit
                                    $stmt_cek_submit_detail = $conn->prepare("SELECT id, submission_text, submitted_at FROM assignment_submissions WHERE student_id = ? AND assignment_id = ?");
                                    $sudah_submit_detail = false;
                                    $submission_data = null; // Initialize
                                    if($stmt_cek_submit_detail){
                                        $stmt_cek_submit_detail->bind_param("ii", $siswa_id, $assignment_id_view);
                                        $stmt_cek_submit_detail->execute();
                                        $res_submit_detail = $stmt_cek_submit_detail->get_result();
                                        if($submission_data = $res_submit_detail->fetch_assoc()){ // Assign and check
                                            $sudah_submit_detail = true;
                                        }
                                        $stmt_cek_submit_detail->close();
                                    }

                                    if($sudah_submit_detail){
                                        echo '<div class="p-4 bg-green-50 border border-green-200 rounded-md">';
                                        echo '<p class="font-semibold text-green-700"><i data-lucide="check-circle" class="w-5 h-5 inline-block mr-2"></i>Tugas Sudah Dikumpulkan</p>';
                                        echo '<p class="text-sm text-slate-600 mt-1">Tanggal kumpul: '.htmlspecialchars(date('d M Y, H:i', strtotime($submission_data['submitted_at']))).'</p>';
                                        if(!empty($submission_data['submission_text'])){
                                            echo '<p class="text-sm text-slate-600 mt-1">Catatan Anda: '.nl2br(htmlspecialchars($submission_data['submission_text'])).'</p>';
                                        }
                                        echo '</div>';
                                    } else {
                                        echo '<h3 class="text-xl font-semibold text-slate-700 mt-8 mb-3">Kumpulkan Tugas</h3>';
                                        echo '<form method="POST" action="dashboard_siswa.php" class="space-y-4">';
                                        echo '<input type="hidden" name="assignment_id" value="' . $tugas['id'] . '">';
                                        echo '<div><label for="submission_text" class="block text-sm font-medium text-slate-700 mb-1">Catatan/Link Pengumpulan (jika tidak melalui Google Drive Guru)</label>';
                                        echo '<textarea name="submission_text" id="submission_text" rows="3" class="form-textarea" placeholder="Contoh: Saya sudah mengumpulkan di GDrive atau link ke pekerjaan saya adalah..."></textarea></div>';
                                        echo '<button type="submit" name="submit_tugas_siswa" class="btn btn-primary"><i data-lucide="send" class="w-4 h-4 mr-2"></i>Kumpulkan Tugas</button>';
                                        echo '</form>';
                                    }

                                } else { echo '<p class="text-red-500">Tugas tidak ditemukan atau tidak tersedia untuk kelas Anda.</p>';}
                                $stmt_detail_tugas->close();
                            } else { echo '<p class="text-red-500">Gagal memuat detail tugas.</p>';}
                        } else { echo '<p class="text-red-500">ID Tugas tidak valid.</p>';}
                        break;

                    case 'notifikasi':
                        echo '<h1 class="text-2xl font-semibold text-slate-800 mb-6">Notifikasi & Pengumuman</h1>';
                         $stmt_notif_siswa = $conn->prepare("SELECT ann.title, ann.content, DATE_FORMAT(ann.created_at, '%d %M %Y, %H:%i') as tgl_pengumuman, u.nama as nama_guru
                                                                 FROM announcements ann
                                                                 JOIN users u ON ann.teacher_id = u.id
                                                                 WHERE ann.target_class = ? OR ann.target_class IS NULL
                                                                 ORDER BY ann.created_at DESC");
                        if ($stmt_notif_siswa) {
                            $stmt_notif_siswa->bind_param("s", $kelas_siswa);
                            $stmt_notif_siswa->execute();
                            $result_notif_siswa = $stmt_notif_siswa->get_result();
                            if ($result_notif_siswa->num_rows > 0) {
                                echo '<div class="space-y-5">';
                                while($notif = $result_notif_siswa->fetch_assoc()){
                                    echo '<div class="item-card p-5">';
                                    echo '<h3 class="text-xl font-semibold text-slate-700 mb-1">' . htmlspecialchars($notif['title']) . '</h3>';
                                    echo '<p class="text-xs text-slate-400 mb-3">Diposting oleh Guru ' . htmlspecialchars($notif['nama_guru']) . ' pada ' . htmlspecialchars($notif['tgl_pengumuman']) . '</p>';
                                    echo '<div class="prose prose-sm max-w-none text-slate-600">' . nl2br(htmlspecialchars($notif['content'])) . '</div>';
                                    echo '</div>';
                                }
                                echo '</div>';
                            } else {
                                 echo '<p class="text-slate-600 text-center py-10"><i data-lucide="message-square-off" class="w-12 h-12 mx-auto text-slate-400 mb-3"></i>Tidak ada pengumuman untuk Anda saat ini.</p>';
                            }
                            $stmt_notif_siswa->close();
                        } else {
                             echo '<p class="text-red-500">Gagal memuat pengumuman.</p>';
                        }
                        break;
                    
                    case 'profil':
                        ?>
                        <h1 class="text-2xl font-semibold text-slate-800 mb-6">Profil Saya</h1>
                        <div class="max-w-md mx-auto">
                            <div class="profile-card p-6 rounded-lg shadow-xl text-center">
                                <?php
                                $current_foto_profil = ($profile_data && !empty($profile_data['foto_profil_url']) && file_exists($profile_data['foto_profil_url'])) ? htmlspecialchars($profile_data['foto_profil_url']) : 'https://placehold.co/128x128/A7F3D0/14532D?text=' . strtoupper(substr($nama_siswa, 0, 1));
                                ?>
                                <img src="<?php echo $current_foto_profil; ?>" alt="Foto Profil" id="imgPreview" class="profile-img-preview mx-auto">
                                <h2 class="text-2xl font-bold mt-3"><?php echo htmlspecialchars($nama_siswa); ?></h2>
                                <p class="text-sm"><?php echo htmlspecialchars($user_email); ?></p>
                                <p class="text-sm">Kelas: <?php echo htmlspecialchars($kelas_siswa); ?></p>
                                <?php if ($profile_data && !empty($profile_data['nama_panggilan'])): ?>
                                    <p class="text-md mt-1">Nama Panggilan: <?php echo htmlspecialchars($profile_data['nama_panggilan']); ?></p>
                                <?php endif; ?>
                            </div>

                            <form method="POST" action="dashboard_siswa.php?page=profil" enctype="multipart/form-data" class="mt-8 space-y-4 bg-white p-6 rounded-lg shadow-md">
                                <h3 class="text-lg font-semibold text-slate-700 border-b pb-2">Edit Profil</h3>
                                <div>
                                    <label for="nama_lengkap" class="block text-sm font-medium text-slate-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                                    <input type="text" name="nama_lengkap" id="nama_lengkap" class="form-input" value="<?php echo htmlspecialchars($nama_siswa); ?>" required>
                                </div>
                                <div>
                                    <label for="nama_panggilan" class="block text-sm font-medium text-slate-700 mb-1">Nama Panggilan</label>
                                    <input type="text" name="nama_panggilan" id="nama_panggilan" class="form-input" placeholder="Nama panggilan kamu" value="<?php echo htmlspecialchars($profile_data['nama_panggilan'] ?? ''); ?>">
                                </div>
                                <div>
                                    <label for="foto_profil_file" class="block text-sm font-medium text-slate-700 mb-1">Unggah Foto Profil Baru (Opsional)</label>
                                    <input type="file" name="foto_profil_file" id="foto_profil_file" class="form-input" accept="image/png, image/jpeg, image/gif">
                                     <p class="mt-1 text-xs text-slate-500">Format: JPG, JPEG, PNG, GIF. Maks: 2MB.</p>
                                </div>
                                <div>
                                    <button type="submit" name="update_profil_siswa" class="btn btn-primary w-full">
                                        <i data-lucide="save" class="w-4 h-4 mr-2"></i>Simpan Perubahan Profil
                                    </button>
                                </div>
                            </form>
                        </div>
                        <?php
                        break;

                    case 'beranda':
                    default:
                        echo '<h1 class="text-2xl font-semibold text-slate-800 mb-6">Selamat Datang Kembali, ' . htmlspecialchars($nama_siswa) . '!</h1>';
                        echo '<p class="text-slate-600">Siap untuk belajar hal baru hari ini? Pilih menu "Lihat Materi" untuk memulai petualangan belajarmu.</p>';
                        
                        echo '<div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-6">';
                        echo '<a href="dashboard_siswa.php?page=lihat_materi" class="block p-6 bg-gradient-to-r from-green-400 to-emerald-500 text-white rounded-lg shadow-lg hover:shadow-xl transition-shadow">';
                        echo '<h3 class="text-xl font-semibold mb-2 flex items-center"><i data-lucide="book-marked" class="w-6 h-6 mr-2"></i>Materi Pelajaran</h3>';
                        echo '<p class="text-sm">Akses semua materi pelajaran yang telah disiapkan gurumu.</p>';
                        echo '</a>';

                        echo '<a href="dashboard_siswa.php?page=tugas" class="block p-6 bg-gradient-to-r from-orange-400 to-amber-500 text-white rounded-lg shadow-lg hover:shadow-xl transition-shadow">';
                        echo '<h3 class="text-xl font-semibold mb-2 flex items-center"><i data-lucide="clipboard-signature" class="w-6 h-6 mr-2"></i>Tugas Sekolah</h3>';
                        echo '<p class="text-sm">Lihat dan kerjakan tugas yang diberikan oleh gurumu.</p>';
                        echo '</a>';
                        echo '</div>';
                        break;
                }
                ?>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize Lucide Icons
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            } else {
                console.error('Lucide library not loaded.');
            }

            // Material locking logic
            document.querySelectorAll('.material-item.locked button, .material-item.locked a').forEach(element => {
                element.addEventListener('click', function(e){
                    if (this.closest('.material-item.locked')) {
                        e.preventDefault();
                        // Ganti alert dengan notifikasi yang lebih baik jika memungkinkan di masa depan
                        // Untuk sekarang, kita akan tetap menggunakan alert sederhana atau membuat custom modal sederhana
                        // Jika Anda memiliki sistem notifikasi toast/modal sendiri, integrasikan di sini
                        const customAlertContainer = document.createElement('div');
                        customAlertContainer.style.cssText = `
                            position: fixed; top: 20px; left: 50%; transform: translateX(-50%); 
                            background-color: #fef2f2; color: #b91c1c; padding: 15px 25px; 
                            border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); 
                            z-index: 1000; font-size: 1rem; border: 1px solid #fecaca;
                            display: flex; align-items: center;
                        `;
                        
                        const iconSvg = `
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-alert-triangle mr-3">
                                <path d="m21.73 18-8-14a2 2 0 0 0-3.46 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
                                <path d="M12 9v4"></path><path d="M12 17h.01"></path>
                            </svg>`;
                        customAlertContainer.innerHTML = iconSvg + 'Selesaikan materi sebelumnya terlebih dahulu!';
                        document.body.appendChild(customAlertContainer);
                        setTimeout(() => {
                            customAlertContainer.remove();
                        }, 3000);
                    }
                });
            });

            // Preview gambar untuk upload foto profil
            const fotoProfilInput = document.getElementById('foto_profil_file');
            const imgPreview = document.getElementById('imgPreview');
            // Pastikan defaultImgSrc mengambil path yang benar atau placeholder jika tidak ada
            const defaultImgSrc = '<?php echo ($profile_data && !empty($profile_data['foto_profil_url']) && file_exists($profile_data['foto_profil_url'])) ? htmlspecialchars($profile_data['foto_profil_url']) : 'https://placehold.co/128x128/A7F3D0/14532D?text=' . strtoupper(substr($nama_siswa, 0, 1)); ?>';

            if(fotoProfilInput && imgPreview){
                fotoProfilInput.addEventListener('change', function(event){
                    const file = event.target.files[0];
                    if(file){
                        const reader = new FileReader();
                        reader.onload = function(e){
                            imgPreview.src = e.target.result;
                        }
                        reader.readAsDataURL(file);
                    } else {
                        // Jika tidak ada file dipilih (misal, dibatalkan), kembalikan ke gambar profil saat ini atau default
                        imgPreview.src = defaultImgSrc;
                    }
                });
            }
        });
    </script>
</body>
</html>
