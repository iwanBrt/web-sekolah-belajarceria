<?php
session_start();
require_once 'conect_db.php'; // Sertakan file koneksi database

// Cek apakah pengguna sudah login dan memiliki peran sebagai guru
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'guru') {
    header("Location: auth.php");
    exit();
}

$guru_id = $_SESSION['user_id'];
$nama_guru = $_SESSION['user_nama'];
$kelas_ajar = $_SESSION['user_kelas']; // Ini akan digunakan untuk mengambil siswa dari kelas yang benar

$error_message = '';
$success_message = '';

// Ambil pesan flash dari session jika ada (setelah redirect)
if(isset($_SESSION['flash_success'])){
    $success_message = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}
if(isset($_SESSION['flash_error'])){
    $error_message = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// --- LOGIKA UNTUK LOGOUT ---
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_unset();
    session_destroy();
    header("Location: auth.php");
    exit();
}

// --- LOGIKA UNTUK BUAT/EDIT MATERI ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && (isset($_POST['submit_materi']) || isset($_POST['update_materi']))) {
    $material_id_edit = isset($_POST['material_id']) ? intval($_POST['material_id']) : null;
    $judul = trim($_POST['judul_materi']);
    $deskripsi = trim($_POST['deskripsi_materi']);
    $kategori = $_POST['kategori_materi'];
    $link_for_barcode_materi = isset($_POST['link_for_barcode_materi']) ? trim($_POST['link_for_barcode_materi']) : '';
    $hidden_barcode_data_url_materi = isset($_POST['hidden_barcode_data_url_materi']) ? $_POST['hidden_barcode_data_url_materi'] : '';
    
    if (empty($judul) || empty($kategori)) {
        $error_message = "Judul dan Kategori Materi wajib diisi.";
    } else {
        $barcode_image_path_db = null;

        // Prioritaskan barcode yang digenerate dari link jika ada
        if (!empty($hidden_barcode_data_url_materi) && !empty($link_for_barcode_materi)) {
            if (preg_match('/^data:image\/png;base64,/', $hidden_barcode_data_url_materi)) {
                $base64_image = substr($hidden_barcode_data_url_materi, strpos($hidden_barcode_data_url_materi, ',') + 1);
                $decoded_image = base64_decode($base64_image);
                if ($decoded_image) {
                    $target_dir_barcode = "uploads/barcodes/";
                    if (!is_dir($target_dir_barcode)) {
                        if (!mkdir($target_dir_barcode, 0777, true) && !is_dir($target_dir_barcode)) {
                            $error_message .= " Gagal membuat direktori uploads/barcodes/.";
                        }
                    }
                    if (empty($error_message)) {
                        $barcode_filename = "qr_materi_" . uniqid() . ".png";
                        $target_file_barcode = $target_dir_barcode . $barcode_filename;
                        if (file_put_contents($target_file_barcode, $decoded_image)) {
                            // Hapus barcode lama jika sedang edit dan barcode baru berhasil disimpan
                            if($material_id_edit && empty($error_message)){
                                $stmt_old_bc = $conn->prepare("SELECT barcode_image_path FROM materials WHERE id = ?");
                                if($stmt_old_bc){
                                    $stmt_old_bc->bind_param("i", $material_id_edit);
                                    $stmt_old_bc->execute();
                                    $res_old_bc = $stmt_old_bc->get_result();
                                    if($old_bc_row = $res_old_bc->fetch_assoc()){
                                        if(!empty($old_bc_row['barcode_image_path']) && file_exists($old_bc_row['barcode_image_path']) && $old_bc_row['barcode_image_path'] != $target_file_barcode){
                                            unlink($old_bc_row['barcode_image_path']);
                                        }
                                    }
                                    $stmt_old_bc->close();
                                }
                            }
                            $barcode_image_path_db = $target_file_barcode;
                        } else {
                            $error_message .= " Gagal menyimpan gambar barcode yang digenerate.";
                        }
                    }
                } else {
                    $error_message .= " Gagal mendekode data URL barcode.";
                }
            } else {
                 $error_message .= " Format Data URL barcode tidak valid.";
            }
        } 
        // Jika tidak ada barcode dari link, coba proses file upload manual
        elseif (isset($_FILES['barcode_image']) && $_FILES['barcode_image']['error'] == 0) {
            $target_dir_barcode = "uploads/barcodes/";
            if (!is_dir($target_dir_barcode)) {
                if (!mkdir($target_dir_barcode, 0777, true) && !is_dir($target_dir_barcode)) {
                    $error_message .= " Gagal membuat direktori uploads/barcodes/.";
                }
            }
            if (empty($error_message)) { 
                $barcode_filename = "custom_barcode_" . uniqid() . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($_FILES["barcode_image"]["name"]));
                $target_file_barcode = $target_dir_barcode . $barcode_filename;
                $imageFileType = strtolower(pathinfo($target_file_barcode,PATHINFO_EXTENSION));
                
                if($imageFileType != "jpg" && $imageFileType != "png" && $imageFileType != "jpeg" && $imageFileType != "gif" ) {
                    $error_message .= " Maaf, hanya file JPG, JPEG, PNG & GIF yang diizinkan untuk barcode custom.";
                } elseif ($_FILES["barcode_image"]["size"] > 2000000) {
                    $error_message .= " Maaf, ukuran file barcode custom terlalu besar (maks 2MB).";
                } else {
                    if (move_uploaded_file($_FILES["barcode_image"]["tmp_name"], $target_file_barcode)) {
                         if($material_id_edit && empty($error_message)){ // Hapus barcode lama jika ada dan ini adalah update
                            $stmt_old_bc = $conn->prepare("SELECT barcode_image_path FROM materials WHERE id = ?");
                            if($stmt_old_bc){
                                $stmt_old_bc->bind_param("i", $material_id_edit);
                                $stmt_old_bc->execute();
                                $res_old_bc = $stmt_old_bc->get_result();
                                if($old_bc_row = $res_old_bc->fetch_assoc()){
                                    if(!empty($old_bc_row['barcode_image_path']) && file_exists($old_bc_row['barcode_image_path']) && $old_bc_row['barcode_image_path'] != $target_file_barcode){
                                        unlink($old_bc_row['barcode_image_path']);
                                    }
                                }
                                $stmt_old_bc->close();
                            }
                        }
                        $barcode_image_path_db = $target_file_barcode;
                    } else {
                        $error_message .= " Gagal mengunggah gambar barcode custom.";
                    }
                }
            }
        } 
        // Jika sedang edit dan tidak ada barcode baru (dari link atau upload), pertahankan yang lama
        elseif ($material_id_edit && empty($link_for_barcode_materi) && empty($_FILES['barcode_image']['name'])) { 
            $stmt_old_barcode = $conn->prepare("SELECT barcode_image_path FROM materials WHERE id = ? AND teacher_id = ?");
            if($stmt_old_barcode){
                $stmt_old_barcode->bind_param("ii", $material_id_edit, $guru_id);
                $stmt_old_barcode->execute();
                $result_old_barcode = $stmt_old_barcode->get_result();
                if($row_old_barcode = $result_old_barcode->fetch_assoc()){
                    $barcode_image_path_db = $row_old_barcode['barcode_image_path'];
                }
                $stmt_old_barcode->close();
            }
        }


        if (empty($error_message)) { 
            if ($material_id_edit) { 
                $stmt_materi = $conn->prepare("UPDATE materials SET title=?, description=?, category=?, barcode_image_path=?, class_target=? WHERE id=? AND teacher_id=?");
                if ($stmt_materi === false) {
                     $error_message = "Gagal menyiapkan statement update materi.";
                } else {
                    $stmt_materi->bind_param("sssssii", $judul, $deskripsi, $kategori, $barcode_image_path_db, $kelas_ajar, $material_id_edit, $guru_id);
                    if ($stmt_materi->execute()) {
                        $_SESSION['flash_success'] = "Materi berhasil diperbarui.";
                        // Logika upload file materi tambahan (jika ada)
                        if (isset($_FILES['material_files']) && !empty(array_filter($_FILES['material_files']['name']))) {
                            // ... (logika hapus file lama dan upload file baru seperti sebelumnya) ...
                             $stmt_select_old_files = $conn->prepare("SELECT id, file_path FROM material_files WHERE material_id = ?");
                            if ($stmt_select_old_files) {
                                $stmt_select_old_files->bind_param("i", $material_id_edit);
                                $stmt_select_old_files->execute();
                                $result_old_files = $stmt_select_old_files->get_result();
                                while ($old_file = $result_old_files->fetch_assoc()) {
                                    if (file_exists($old_file['file_path'])) unlink($old_file['file_path']);
                                }
                                $stmt_select_old_files->close();
                                $stmt_delete_old_db_files = $conn->prepare("DELETE FROM material_files WHERE material_id = ?");
                                if ($stmt_delete_old_db_files) {
                                    $stmt_delete_old_db_files->bind_param("i", $material_id_edit);
                                    $stmt_delete_old_db_files->execute();
                                    $stmt_delete_old_db_files->close();
                                }
                            }
                            $target_dir_files = "uploads/materials/";
                            if (!is_dir($target_dir_files)) mkdir($target_dir_files, 0777, true);
                            foreach ($_FILES['material_files']['name'] as $key => $name) {
                                if ($_FILES['material_files']['error'][$key] == 0) {
                                    $file_filename = uniqid("file_") . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($name));
                                    $target_file_upload = $target_dir_files . $file_filename;
                                    if (move_uploaded_file($_FILES['material_files']['tmp_name'][$key], $target_file_upload)) {
                                        $file_type = $_FILES['material_files']['type'][$key];
                                        $stmt_file = $conn->prepare("INSERT INTO material_files (material_id, file_name, file_path, file_type) VALUES (?, ?, ?, ?)");
                                        if($stmt_file) {
                                            $stmt_file->bind_param("isss", $material_id_edit, $name, $target_file_upload, $file_type);
                                            $stmt_file->execute();                                           
                                            $stmt_file->close();
                                        } else { $error_message .= " Gagal menyiapkan statement untuk file: " . htmlspecialchars($name); }
                                    } else { $error_message .= " Gagal mengunggah file: " . htmlspecialchars($name); }
                                }
                            }
                        }
                    } else {
                        $error_message = "Gagal memperbarui materi: " . htmlspecialchars($stmt_materi->error);
                    }
                    $stmt_materi->close();
                }
                 if(empty($error_message)) {header("Location: dashboard_guru.php?page=lihat_materi"); exit();}
            } else { 
                $stmt_materi = $conn->prepare("INSERT INTO materials (teacher_id, title, description, category, barcode_image_path, class_target, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                if ($stmt_materi === false) {
                     $error_message = "Gagal menyiapkan statement simpan materi.";
                } else {
                    $stmt_materi->bind_param("isssss", $guru_id, $judul, $deskripsi, $kategori, $barcode_image_path_db, $kelas_ajar);
                    if ($stmt_materi->execute()) {
                        $new_material_id = $stmt_materi->insert_id;
                        $_SESSION['flash_success'] = "Materi berhasil disimpan.";
                        // Logika upload file materi tambahan (jika ada)
                        if (isset($_FILES['material_files']) && !empty(array_filter($_FILES['material_files']['name']))) {
                           // ... (logika upload file baru seperti sebelumnya) ...
                            $target_dir_files = "uploads/materials/";
                            if (!is_dir($target_dir_files)) {
                                if (!mkdir($target_dir_files, 0777, true) && !is_dir($target_dir_files)) {
                                     $error_message .= " Gagal membuat direktori uploads/materials/.";
                                }
                            }
                            if(empty($error_message)){ 
                                foreach ($_FILES['material_files']['name'] as $key => $name) {
                                    if ($_FILES['material_files']['error'][$key] == 0) {
                                        $file_filename = uniqid("file_") . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($name));
                                        $target_file_upload = $target_dir_files . $file_filename;
                                        if (move_uploaded_file($_FILES['material_files']['tmp_name'][$key], $target_file_upload)) {
                                            $file_type = $_FILES['material_files']['type'][$key];
                                            $stmt_file = $conn->prepare("INSERT INTO material_files (material_id, file_name, file_path, file_type) VALUES (?, ?, ?, ?)");
                                            if($stmt_file) {
                                                $stmt_file->bind_param("isss", $new_material_id, $name, $target_file_upload, $file_type);
                                                $stmt_file->execute();
                                                $stmt_file->close();
                                            } else { $error_message .= " Gagal menyiapkan statement untuk file: " . htmlspecialchars($name); }
                                        } else { $error_message .= " Gagal mengunggah file: " . htmlspecialchars($name); }
                                    }
                                }
                            }
                        }
                         if(empty($error_message)) {header("Location: dashboard_guru.php?page=lihat_materi"); exit();}
                    } else {
                        $error_message = "Gagal menyimpan materi: " . htmlspecialchars($stmt_materi->error);
                    }
                    $stmt_materi->close();
                }
            }
        }
    }
}

// --- LOGIKA UNTUK HAPUS MATERI ---
if (isset($_GET['action']) && $_GET['action'] == 'hapus_materi' && isset($_GET['id'])) {
    $material_id_hapus = intval($_GET['id']);
    $conn->begin_transaction(); 
    try {
        $stmt_select_files = $conn->prepare("SELECT file_path FROM material_files WHERE material_id = ?");
        if ($stmt_select_files) {
            $stmt_select_files->bind_param("i", $material_id_hapus);
            $stmt_select_files->execute();
            $result_files = $stmt_select_files->get_result();
            while ($row_file = $result_files->fetch_assoc()) {
                if (!empty($row_file['file_path']) && file_exists($row_file['file_path'])) {
                    unlink($row_file['file_path']);
                }
            }
            $stmt_select_files->close();
            $stmt_delete_files = $conn->prepare("DELETE FROM material_files WHERE material_id = ?");
            if($stmt_delete_files){
                $stmt_delete_files->bind_param("i", $material_id_hapus);
                $stmt_delete_files->execute();
                $stmt_delete_files->close();
            } else { throw new Exception("Gagal menyiapkan statement hapus file materi."); }
        } else { throw new Exception("Gagal menyiapkan statement pilih file materi."); }

        $stmt_select_barcode = $conn->prepare("SELECT barcode_image_path FROM materials WHERE id = ? AND teacher_id = ?");
        if ($stmt_select_barcode) {
            $stmt_select_barcode->bind_param("ii", $material_id_hapus, $guru_id);
            $stmt_select_barcode->execute();
            $result_barcode = $stmt_select_barcode->get_result();
            if ($row_barcode = $result_barcode->fetch_assoc()) {
                if (!empty($row_barcode['barcode_image_path']) && file_exists($row_barcode['barcode_image_path'])) {
                    unlink($row_barcode['barcode_image_path']);
                }
            }
            $stmt_select_barcode->close();
        } else { throw new Exception("Gagal menyiapkan statement pilih barcode."); }

        $stmt_hapus = $conn->prepare("DELETE FROM materials WHERE id = ? AND teacher_id = ?");
        if ($stmt_hapus) {
            $stmt_hapus->bind_param("ii", $material_id_hapus, $guru_id);
            if (!$stmt_hapus->execute()) throw new Exception("Gagal menghapus data materi utama.");
            $stmt_hapus->close();
            $conn->commit(); 
            $_SESSION['flash_success'] = "Materi berhasil dihapus.";
        } else { throw new Exception("Gagal menyiapkan statement hapus materi utama."); }
    } catch (Exception $e) {
        $conn->rollback(); 
        $_SESSION['flash_error'] = "Gagal menghapus materi: " . $e->getMessage();
    }
    header("Location: dashboard_guru.php?page=lihat_materi");
    exit();
}

// --- LOGIKA UNTUK BUAT/EDIT TUGAS ---
// Pastikan tabel 'assignments' memiliki kolom barcode_image_path VARCHAR(255) NULL
if ($_SERVER["REQUEST_METHOD"] == "POST" && (isset($_POST['submit_tugas']) || isset($_POST['update_tugas']))) {
    $assignment_id_edit = isset($_POST['assignment_id']) ? intval($_POST['assignment_id']) : null;
    $judul_tugas = trim($_POST['judul_tugas']);
    $deskripsi_tugas = trim($_POST['deskripsi_tugas']);
    $deadline_tugas = !empty($_POST['deadline_tugas']) ? $_POST['deadline_tugas'] : null;
    $link_gdrive = trim($_POST['link_gdrive']);
    $link_for_barcode_tugas = isset($_POST['link_for_barcode_tugas']) ? trim($_POST['link_for_barcode_tugas']) : '';
    $hidden_barcode_data_url_tugas = isset($_POST['hidden_barcode_data_url_tugas']) ? $_POST['hidden_barcode_data_url_tugas'] : '';

    if (empty($judul_tugas)) {
        $error_message = "Judul Tugas wajib diisi.";
    } else {
        $barcode_image_path_tugas_db = null;
        // Prioritaskan barcode yang digenerate dari link jika ada
        if (!empty($hidden_barcode_data_url_tugas) && !empty($link_for_barcode_tugas)) {
            if (preg_match('/^data:image\/png;base64,/', $hidden_barcode_data_url_tugas)) {
                $base64_image_tugas = substr($hidden_barcode_data_url_tugas, strpos($hidden_barcode_data_url_tugas, ',') + 1);
                $decoded_image_tugas = base64_decode($base64_image_tugas);
                if ($decoded_image_tugas) {
                    $target_dir_barcode_tugas = "uploads/barcodes/"; // Gunakan direktori yang sama atau beda
                    if (!is_dir($target_dir_barcode_tugas)) {
                        if (!mkdir($target_dir_barcode_tugas, 0777, true) && !is_dir($target_dir_barcode_tugas)) {
                            $error_message .= " Gagal membuat direktori uploads/barcodes/ untuk tugas.";
                        }
                    }
                    if (empty($error_message)) {
                        $barcode_filename_tugas = "qr_tugas_" . uniqid() . ".png";
                        $target_file_barcode_tugas = $target_dir_barcode_tugas . $barcode_filename_tugas;
                        if (file_put_contents($target_file_barcode_tugas, $decoded_image_tugas)) {
                             if($assignment_id_edit && empty($error_message)){ // Hapus barcode lama jika ada dan ini adalah update
                                $stmt_old_bc_tugas = $conn->prepare("SELECT barcode_image_path FROM assignments WHERE id = ?");
                                if($stmt_old_bc_tugas){
                                    $stmt_old_bc_tugas->bind_param("i", $assignment_id_edit);
                                    $stmt_old_bc_tugas->execute();
                                    $res_old_bc_tugas = $stmt_old_bc_tugas->get_result();
                                    if($old_bc_row_tugas = $res_old_bc_tugas->fetch_assoc()){
                                        if(!empty($old_bc_row_tugas['barcode_image_path']) && file_exists($old_bc_row_tugas['barcode_image_path']) && $old_bc_row_tugas['barcode_image_path'] != $target_file_barcode_tugas){
                                            unlink($old_bc_row_tugas['barcode_image_path']);
                                        }
                                    }
                                    $stmt_old_bc_tugas->close();
                                }
                            }
                            $barcode_image_path_tugas_db = $target_file_barcode_tugas;
                        } else {
                            $error_message .= " Gagal menyimpan gambar barcode tugas yang digenerate.";
                        }
                    }
                } else { $error_message .= " Gagal mendekode data URL barcode tugas."; }
            } else { $error_message .= " Format Data URL barcode tugas tidak valid.";}
        } 
        // Jika sedang edit dan tidak ada barcode baru dari link, pertahankan yang lama
        elseif ($assignment_id_edit && empty($link_for_barcode_tugas)) { 
            $stmt_old_barcode_tugas = $conn->prepare("SELECT barcode_image_path FROM assignments WHERE id = ? AND teacher_id = ?");
            if($stmt_old_barcode_tugas){
                $stmt_old_barcode_tugas->bind_param("ii", $assignment_id_edit, $guru_id);
                $stmt_old_barcode_tugas->execute();
                $result_old_barcode_tugas = $stmt_old_barcode_tugas->get_result();
                if($row_old_barcode_tugas = $result_old_barcode_tugas->fetch_assoc()){
                    $barcode_image_path_tugas_db = $row_old_barcode_tugas['barcode_image_path'];
                }
                $stmt_old_barcode_tugas->close();
            }
        }


        if (empty($error_message)) {
            if ($assignment_id_edit) {
                $stmt_tugas = $conn->prepare("UPDATE assignments SET title=?, description=?, due_date=?, google_drive_link=?, barcode_image_path=? WHERE id=? AND teacher_id=?");
                if ($stmt_tugas === false) { $error_message = "Gagal menyiapkan update tugas."; }
                else {
                    $stmt_tugas->bind_param("sssssii", $judul_tugas, $deskripsi_tugas, $deadline_tugas, $link_gdrive, $barcode_image_path_tugas_db, $assignment_id_edit, $guru_id);
                    if ($stmt_tugas->execute()) {
                        $_SESSION['flash_success'] = "Tugas berhasil diperbarui.";
                        header("Location: dashboard_guru.php?page=lihat_tugas"); exit();
                    } else { $error_message = "Gagal memperbarui tugas: " . htmlspecialchars($stmt_tugas->error); }
                    $stmt_tugas->close();
                }
            } else {
                $stmt_tugas = $conn->prepare("INSERT INTO assignments (teacher_id, title, description, due_date, google_drive_link, class_target, barcode_image_path, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                if ($stmt_tugas === false) { $error_message = "Gagal menyiapkan simpan tugas."; } 
                else {
                    $stmt_tugas->bind_param("issssss", $guru_id, $judul_tugas, $deskripsi_tugas, $deadline_tugas, $link_gdrive, $kelas_ajar, $barcode_image_path_tugas_db);
                    if ($stmt_tugas->execute()) {
                        $_SESSION['flash_success'] = "Tugas berhasil dibuat.";
                        header("Location: dashboard_guru.php?page=lihat_tugas"); exit();
                    } else { $error_message = "Gagal membuat tugas: " . htmlspecialchars($stmt_tugas->error); }
                    $stmt_tugas->close();
                }
            }
        }
    }
}
// --- LOGIKA HAPUS TUGAS ---
if (isset($_GET['action']) && $_GET['action'] == 'hapus_tugas' && isset($_GET['id'])) {
    $assignment_id_hapus = intval($_GET['id']);
    // Pertama, ambil path barcode untuk dihapus dari server jika ada
    $stmt_get_barcode = $conn->prepare("SELECT barcode_image_path FROM assignments WHERE id = ? AND teacher_id = ?");
    if($stmt_get_barcode){
        $stmt_get_barcode->bind_param("ii", $assignment_id_hapus, $guru_id);
        $stmt_get_barcode->execute();
        $result_barcode = $stmt_get_barcode->get_result();
        if($row_barcode = $result_barcode->fetch_assoc()){
            if(!empty($row_barcode['barcode_image_path']) && file_exists($row_barcode['barcode_image_path'])){
                unlink($row_barcode['barcode_image_path']);
            }
        }
        $stmt_get_barcode->close();
    }

    $stmt_hapus_tugas = $conn->prepare("DELETE FROM assignments WHERE id = ? AND teacher_id = ?");
    if ($stmt_hapus_tugas) {
        $stmt_hapus_tugas->bind_param("ii", $assignment_id_hapus, $guru_id);
        if ($stmt_hapus_tugas->execute()) {
            $_SESSION['flash_success'] = "Tugas berhasil dihapus.";
        } else {
            $_SESSION['flash_error'] = "Gagal menghapus tugas.";
        }
        $stmt_hapus_tugas->close();
    } else {
        $_SESSION['flash_error'] = "Gagal menyiapkan penghapusan tugas.";
    }
    header("Location: dashboard_guru.php?page=lihat_tugas");
    exit();
}


// --- LOGIKA UNTUK KUIS ---
// --- LOGIKA UNTUK KUIS ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['simpan_kuis_draft']) || isset($_POST['simpan_dan_tambah_soal'])) {
        $quiz_id_edit = isset($_POST['quiz_id']) ? intval($_POST['quiz_id']) : null;
        $judul_kuis = trim($_POST['judul_kuis']);
        $deskripsi_kuis = trim($_POST['deskripsi_kuis']);
        $batas_waktu = intval($_POST['batas_waktu_kuis']);

        if (empty($judul_kuis)) {
            $error_message = "Judul Kuis wajib diisi.";
        } else {
            if ($quiz_id_edit) { 
                // PERUBAHAN DIMULAI: Tambah class_target ke UPDATE kuis
                $stmt_kuis = $conn->prepare("UPDATE quizzes SET title=?, description=?, time_limit_minutes=?, class_target=? WHERE id=? AND teacher_id=?");
                 if ($stmt_kuis === false) { $error_message = "Gagal menyiapkan update kuis: " . $conn->error;}
                 else {
                    $stmt_kuis->bind_param("ssisii", $judul_kuis, $deskripsi_kuis, $batas_waktu, $kelas_ajar, $quiz_id_edit, $guru_id);
                // PERUBAHAN SELESAI
                    if ($stmt_kuis->execute()) {
                        $current_quiz_id = $quiz_id_edit;
                        $_SESSION['flash_success'] = "Detail kuis berhasil diperbarui.";
                    } else { $error_message = "Gagal memperbarui kuis: " . $stmt_kuis->error;}
                    $stmt_kuis->close();
                 }
            } else { 
                // PERUBAHAN DIMULAI: Tambah class_target ke INSERT kuis
                $stmt_kuis = $conn->prepare("INSERT INTO quizzes (teacher_id, title, description, time_limit_minutes, class_target, status, created_at) VALUES (?, ?, ?, ?, ?, 'draft', NOW())");
                if ($stmt_kuis === false) { $error_message = "Gagal menyiapkan simpan kuis: " . $conn->error;}
                else {
                    $stmt_kuis->bind_param("issis", $guru_id, $judul_kuis, $deskripsi_kuis, $batas_waktu, $kelas_ajar);
                // PERUBAHAN SELESAI
                    if ($stmt_kuis->execute()) {
                        $current_quiz_id = $stmt_kuis->insert_id;
                        $_SESSION['flash_success'] = "Kuis '" . htmlspecialchars($judul_kuis) . "' berhasil disimpan sebagai draft.";
                    } else { $error_message = "Gagal menyimpan kuis: " . $stmt_kuis->error;}
                    $stmt_kuis->close();
                }
            }

            if (empty($error_message) && isset($_POST['simpan_dan_tambah_soal']) && isset($current_quiz_id)) {
                header("Location: dashboard_guru.php?page=kelola_soal_kuis&quiz_id=" . $current_quiz_id);
                exit();
            } elseif (empty($error_message) && isset($current_quiz_id)) {
                 header("Location: dashboard_guru.php?page=lihat_kuis"); 
                 exit();
            }
        }
    } elseif (isset($_POST['tambah_pertanyaan_kuis'])) {
        $quiz_id_for_question = intval($_POST['quiz_id_for_question']);
        $question_text = trim($_POST['question_text']);
        $options = isset($_POST['options']) ? $_POST['options'] : []; 
        $correct_option_index = isset($_POST['correct_option']) ? intval($_POST['correct_option']) : -1; 

        if (empty($question_text) || count(array_filter($options)) < 2 || $correct_option_index < 0 || $correct_option_index >= count($options) || empty(trim($options[$correct_option_index]))) {
            $_SESSION['flash_error'] = "Teks pertanyaan, minimal 2 pilihan jawaban yang terisi, dan pilihan jawaban benar wajib diisi.";
        } else {
            $stmt_check_quiz_owner = $conn->prepare("SELECT id FROM quizzes WHERE id = ? AND teacher_id = ?");
            if($stmt_check_quiz_owner){
                $stmt_check_quiz_owner->bind_param("ii", $quiz_id_for_question, $guru_id);
                $stmt_check_quiz_owner->execute();
                if($stmt_check_quiz_owner->get_result()->num_rows == 1){
                    $conn->begin_transaction();
                    try {
                        $stmt_q = $conn->prepare("INSERT INTO quiz_questions (quiz_id, question_text, question_type) VALUES (?, ?, 'pilihan_ganda')");
                        if(!$stmt_q) throw new Exception("Gagal menyiapkan statement pertanyaan: " . $conn->error);
                        $stmt_q->bind_param("is", $quiz_id_for_question, $question_text);
                        if(!$stmt_q->execute()) throw new Exception("Gagal menyimpan pertanyaan: " . $stmt_q->error);
                        $question_id = $stmt_q->insert_id;
                        $stmt_q->close();

                        foreach ($options as $index => $option_text_raw) {
                            $option_text = trim($option_text_raw);
                            if (!empty($option_text)) { 
                                $is_correct = ($index === $correct_option_index);
                                $stmt_opt = $conn->prepare("INSERT INTO quiz_options (question_id, option_text, is_correct) VALUES (?, ?, ?)");
                                if(!$stmt_opt) throw new Exception("Gagal menyiapkan statement opsi: " . $conn->error);
                                $stmt_opt->bind_param("isi", $question_id, $option_text, $is_correct);
                                if(!$stmt_opt->execute()) throw new Exception("Gagal menyimpan opsi: " . $stmt_opt->error);
                                $stmt_opt->close();
                            }
                        }
                        $conn->commit();
                        $_SESSION['flash_success'] = "Pertanyaan berhasil ditambahkan ke kuis.";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $_SESSION['flash_error'] = "Gagal menambahkan pertanyaan: " . $e->getMessage();
                    }
                } else {
                     $_SESSION['flash_error'] = "Anda tidak berhak menambah soal ke kuis ini.";
                }
                $stmt_check_quiz_owner->close();
            } else {
                 $_SESSION['flash_error'] = "Gagal memverifikasi pemilik kuis.";
            }
        }
        header("Location: dashboard_guru.php?page=kelola_soal_kuis&quiz_id=" . $quiz_id_for_question);
        exit();
    } elseif (isset($_POST['update_status_kuis'])) {
        $quiz_id_status = intval($_POST['quiz_id_status']);
        $new_status = $_POST['new_status'];
        if (in_array($new_status, ['draft', 'aktif', 'nonaktif'])) {
            // PERUBAHAN DIMULAI: Pastikan guru hanya bisa ubah status kuis miliknya
            $stmt_status = $conn->prepare("UPDATE quizzes SET status = ? WHERE id = ? AND teacher_id = ?");
            if($stmt_status){
                $stmt_status->bind_param("sii", $new_status, $quiz_id_status, $guru_id);
            // PERUBAHAN SELESAI
                if($stmt_status->execute()){
                     // Cek apakah ada baris yang terpengaruh, untuk memastikan kuis milik guru tersebut
                    if ($stmt_status->affected_rows > 0) {
                        $_SESSION['flash_success'] = "Status kuis berhasil diperbarui menjadi " . ucfirst($new_status) . ".";
                    } else {
                         $_SESSION['flash_error'] = "Gagal memperbarui status kuis. Kuis tidak ditemukan atau bukan milik Anda.";
                    }
                } else {
                    $_SESSION['flash_error'] = "Gagal memperbarui status kuis: " . $stmt_status->error;
                }
                $stmt_status->close();
            } else {
                $_SESSION['flash_error'] = "Gagal menyiapkan perubahan status kuis: " . $conn->error;
            }
        } else {
            $_SESSION['flash_error'] = "Status kuis tidak valid.";
        }
        header("Location: dashboard_guru.php?page=lihat_kuis");
        exit();
    }
    elseif (isset($_POST['update_pertanyaan_kuis'])) {
        $question_id_edit = intval($_POST['question_id_edit']);
        $quiz_id_for_edit = intval($_POST['quiz_id_for_edit']); 
        $question_text_edit = trim($_POST['question_text_edit']);
        $options_edit = isset($_POST['options_edit']) ? $_POST['options_edit'] : []; 
        $option_ids_edit = isset($_POST['option_ids_edit']) ? $_POST['option_ids_edit'] : []; 
        $correct_option_value_edit = isset($_POST['correct_option_edit']) ? $_POST['correct_option_edit'] : null; 

        if (empty($question_text_edit) || count(array_filter($options_edit)) < 2 || $correct_option_value_edit === null) {
            $_SESSION['flash_error'] = "Teks pertanyaan, minimal 2 pilihan jawaban, dan pilihan jawaban benar wajib diisi saat edit.";
        } else {
            $stmt_check_owner = $conn->prepare("SELECT q.id FROM quiz_questions qq JOIN quizzes q ON qq.quiz_id = q.id WHERE qq.id = ? AND q.teacher_id = ? AND q.id = ?");
            if($stmt_check_owner){
                $stmt_check_owner->bind_param("iii", $question_id_edit, $guru_id, $quiz_id_for_edit);
                $stmt_check_owner->execute();
                if($stmt_check_owner->get_result()->num_rows == 1){
                    $conn->begin_transaction();
                    try {
                        $stmt_update_q = $conn->prepare("UPDATE quiz_questions SET question_text = ? WHERE id = ?");
                        if(!$stmt_update_q) throw new Exception("Gagal menyiapkan update pertanyaan: " . $conn->error);
                        $stmt_update_q->bind_param("si", $question_text_edit, $question_id_edit);
                        if(!$stmt_update_q->execute()) throw new Exception("Gagal update pertanyaan: " . $stmt_update_q->error);
                        $stmt_update_q->close();

                        foreach ($options_edit as $index => $option_text_raw) {
                            $option_text = trim($option_text_raw);
                            $option_id = isset($option_ids_edit[$index]) ? intval($option_ids_edit[$index]) : null;
                            $is_correct = ($option_id !== null && $option_id == $correct_option_value_edit);

                            if (!empty($option_text)) { 
                                if ($option_id) { 
                                    $stmt_update_opt = $conn->prepare("UPDATE quiz_options SET option_text = ?, is_correct = ? WHERE id = ? AND question_id = ?");
                                    if(!$stmt_update_opt) throw new Exception("Gagal menyiapkan update opsi: " . $conn->error);
                                    $stmt_update_opt->bind_param("siii", $option_text, $is_correct, $option_id, $question_id_edit);
                                    if(!$stmt_update_opt->execute()) throw new Exception("Gagal update opsi: " . $stmt_update_opt->error);
                                    $stmt_update_opt->close();
                                } else { 
                                    $is_correct_new_opt = ($correct_option_value_edit === "new_".$index); 
                                    $stmt_insert_opt = $conn->prepare("INSERT INTO quiz_options (question_id, option_text, is_correct) VALUES (?, ?, ?)");
                                     if(!$stmt_insert_opt) throw new Exception("Gagal menyiapkan insert opsi baru: " . $conn->error);
                                    $stmt_insert_opt->bind_param("isi", $question_id_edit, $option_text, $is_correct_new_opt); 
                                    if(!$stmt_insert_opt->execute()) throw new Exception("Gagal insert opsi baru: " . $stmt_insert_opt->error);
                                    $stmt_insert_opt->close();
                                }
                            } elseif ($option_id) { 
                                $stmt_delete_opt = $conn->prepare("DELETE FROM quiz_options WHERE id = ?");
                                if(!$stmt_delete_opt) throw new Exception("Gagal menyiapkan hapus opsi: " . $conn->error);
                                $stmt_delete_opt->bind_param("i", $option_id);
                                if(!$stmt_delete_opt->execute()) throw new Exception("Gagal hapus opsi: " . $stmt_delete_opt->error);
                                $stmt_delete_opt->close();
                            }
                        }
                        $conn->commit();
                        $_SESSION['flash_success'] = "Pertanyaan berhasil diperbarui.";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $_SESSION['flash_error'] = "Gagal memperbarui pertanyaan: " . $e->getMessage();
                    }
                } else {
                    $_SESSION['flash_error'] = "Anda tidak berhak mengedit soal ini.";
                }
                $stmt_check_owner->close();
            } else {
                $_SESSION['flash_error'] = "Gagal memverifikasi pemilik soal/kuis.";
            }
        }
        header("Location: dashboard_guru.php?page=kelola_soal_kuis&quiz_id=" . $quiz_id_for_edit);
        exit();
    }
}
// --- LOGIKA HAPUS SOAL KUIS ---
if (isset($_GET['action']) && $_GET['action'] == 'hapus_soal_kuis' && isset($_GET['question_id']) && isset($_GET['quiz_id'])) {
    $question_id_hapus = intval($_GET['question_id']);
    $quiz_id_redirect = intval($_GET['quiz_id']);

    $stmt_check_owner_del = $conn->prepare("SELECT q.id FROM quiz_questions qq JOIN quizzes q ON qq.quiz_id = q.id WHERE qq.id = ? AND q.teacher_id = ? AND q.id = ?");
    if($stmt_check_owner_del){
        $stmt_check_owner_del->bind_param("iii", $question_id_hapus, $guru_id, $quiz_id_redirect);
        $stmt_check_owner_del->execute();
        if($stmt_check_owner_del->get_result()->num_rows == 1){
            $conn->begin_transaction();
            try {
                $stmt_del_ans_q = $conn->prepare("DELETE FROM quiz_answers WHERE question_id = ?");
                if(!$stmt_del_ans_q) throw new Exception("Gagal siapkan hapus jawaban soal.");
                $stmt_del_ans_q->bind_param("i", $question_id_hapus);
                if(!$stmt_del_ans_q->execute()) throw new Exception("Gagal hapus jawaban soal.");
                $stmt_del_ans_q->close();

                $stmt_del_opt_q = $conn->prepare("DELETE FROM quiz_options WHERE question_id = ?");
                if(!$stmt_del_opt_q) throw new Exception("Gagal siapkan hapus opsi soal.");
                $stmt_del_opt_q->bind_param("i", $question_id_hapus);
                if(!$stmt_del_opt_q->execute()) throw new Exception("Gagal hapus opsi soal.");
                $stmt_del_opt_q->close();

                $stmt_del_q_main = $conn->prepare("DELETE FROM quiz_questions WHERE id = ?");
                if(!$stmt_del_q_main) throw new Exception("Gagal siapkan hapus pertanyaan utama.");
                $stmt_del_q_main->bind_param("i", $question_id_hapus);
                if(!$stmt_del_q_main->execute()) throw new Exception("Gagal hapus pertanyaan utama.");
                $stmt_del_q_main->close();

                $conn->commit();
                $_SESSION['flash_success'] = "Pertanyaan berhasil dihapus dari kuis.";
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['flash_error'] = "Gagal menghapus pertanyaan: " . $e->getMessage();
            }
        } else {
            $_SESSION['flash_error'] = "Anda tidak berhak menghapus soal ini.";
        }
        $stmt_check_owner_del->close();
    } else {
         $_SESSION['flash_error'] = "Gagal memverifikasi pemilik soal/kuis untuk penghapusan.";
    }
    header("Location: dashboard_guru.php?page=kelola_soal_kuis&quiz_id=" . $quiz_id_redirect);
    exit();
}

// --- LOGIKA HAPUS KUIS ---
if (isset($_GET['action']) && $_GET['action'] == 'hapus_kuis' && isset($_GET['id'])) {
    $quiz_id_hapus = intval($_GET['id']);
    $conn->begin_transaction();
    try {
        $stmt_del_ans = $conn->prepare("DELETE qa FROM quiz_answers qa JOIN quiz_questions qq ON qa.question_id = qq.id WHERE qq.quiz_id = ?");
        if($stmt_del_ans){ $stmt_del_ans->bind_param("i", $quiz_id_hapus); $stmt_del_ans->execute(); $stmt_del_ans->close(); } 
        else { throw new Exception("Gagal hapus jawaban kuis.");}

        $stmt_del_opt = $conn->prepare("DELETE qo FROM quiz_options qo JOIN quiz_questions qq ON qo.question_id = qq.id WHERE qq.quiz_id = ?");
        if($stmt_del_opt){ $stmt_del_opt->bind_param("i", $quiz_id_hapus); $stmt_del_opt->execute(); $stmt_del_opt->close(); }
        else { throw new Exception("Gagal hapus opsi kuis.");}
        
        $stmt_del_q = $conn->prepare("DELETE FROM quiz_questions WHERE quiz_id = ?");
        if($stmt_del_q){ $stmt_del_q->bind_param("i", $quiz_id_hapus); $stmt_del_q->execute(); $stmt_del_q->close(); }
        else { throw new Exception("Gagal hapus pertanyaan kuis.");}

        $stmt_del_att = $conn->prepare("DELETE FROM quiz_attempts WHERE quiz_id = ?");
         if($stmt_del_att){ $stmt_del_att->bind_param("i", $quiz_id_hapus); $stmt_del_att->execute(); $stmt_del_att->close(); }
         else { throw new Exception("Gagal hapus attempt kuis.");}

        $stmt_del_quiz = $conn->prepare("DELETE FROM quizzes WHERE id = ? AND teacher_id = ?");
        if($stmt_del_quiz){
            $stmt_del_quiz->bind_param("ii", $quiz_id_hapus, $guru_id);
            if($stmt_del_quiz->execute()){
                $conn->commit();
                $_SESSION['flash_success'] = "Kuis berhasil dihapus beserta semua data terkait.";
            } else { throw new Exception("Gagal menghapus kuis utama.");}
            $stmt_del_quiz->close();
        } else { throw new Exception("Gagal menyiapkan statement hapus kuis.");}

    } catch (Exception $e){
        $conn->rollback();
        $_SESSION['flash_error'] = "Gagal menghapus kuis: " . $e->getMessage();
    }
    header("Location: dashboard_guru.php?page=lihat_kuis");
    exit();
}

// --- LOGIKA UNTUK PENGUMUMAN (CREATE, UPDATE, DELETE) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_pengumuman'])) {
    $judul_pengumuman = trim($_POST['judul_pengumuman']);
    $isi_pengumuman = trim($_POST['isi_pengumuman']);

    if (empty($judul_pengumuman) || empty($isi_pengumuman)) {
        $error_message = "Judul dan Isi Pengumuman wajib diisi.";
    } else {
        $stmt_pengumuman = $conn->prepare("INSERT INTO announcements (teacher_id, title, content, target_class, created_at) VALUES (?, ?, ?, ?, NOW())");
        if ($stmt_pengumuman === false) {
             error_log("MySQLi prepare failed (insert announcement): (" . $conn->errno . ") " . $conn->error);
            $error_message = "Gagal menyiapkan statement simpan pengumuman.";
        } else {
            $stmt_pengumuman->bind_param("isss", $guru_id, $judul_pengumuman, $isi_pengumuman, $kelas_ajar);
            if ($stmt_pengumuman->execute()) {
                $_SESSION['flash_success'] = "Pengumuman berhasil dibuat.";
                header("Location: dashboard_guru.php?page=lihat_pengumuman"); exit();
            } else {
                error_log("MySQLi execute failed (insert announcement): (" . $stmt_pengumuman->errno . ") " . $stmt_pengumuman->error);
                $error_message = "Gagal membuat pengumuman: " . htmlspecialchars($stmt_pengumuman->error);
            }
            $stmt_pengumuman->close();
        }
    }
}
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_pengumuman'])) {
    $announcement_id_edit = intval($_POST['announcement_id']);
    $judul_pengumuman = trim($_POST['judul_pengumuman']);
    $isi_pengumuman = trim($_POST['isi_pengumuman']);

    if (empty($judul_pengumuman) || empty($isi_pengumuman)) {
        $error_message = "Judul dan Isi Pengumuman wajib diisi.";
    } else {
        $stmt_update_ann = $conn->prepare("UPDATE announcements SET title = ?, content = ? WHERE id = ? AND teacher_id = ?");
        if ($stmt_update_ann) {
            $stmt_update_ann->bind_param("ssii", $judul_pengumuman, $isi_pengumuman, $announcement_id_edit, $guru_id);
            if ($stmt_update_ann->execute()) {
                $_SESSION['flash_success'] = "Pengumuman berhasil diperbarui.";
                header("Location: dashboard_guru.php?page=lihat_pengumuman"); exit();
            } else {
                $error_message = "Gagal memperbarui pengumuman.";
            }
            $stmt_update_ann->close();
        } else {
            $error_message = "Gagal menyiapkan update pengumuman.";
        }
    }
}
if (isset($_GET['action']) && $_GET['action'] == 'hapus_pengumuman' && isset($_GET['id'])) {
    $announcement_id_hapus = intval($_GET['id']);
    $stmt_delete_ann = $conn->prepare("DELETE FROM announcements WHERE id = ? AND teacher_id = ?");
    if ($stmt_delete_ann) {
        $stmt_delete_ann->bind_param("ii", $announcement_id_hapus, $guru_id);
        if ($stmt_delete_ann->execute()) {
            $_SESSION['flash_success'] = "Pengumuman berhasil dihapus.";
        } else {
            $_SESSION['flash_error'] = "Gagal menghapus pengumuman.";
        }
        $stmt_delete_ann->close();
    } else {
        $_SESSION['flash_error'] = "Gagal menyiapkan penghapusan pengumuman.";
    }
    header("Location: dashboard_guru.php?page=lihat_pengumuman");
    exit();
}

$page = isset($_GET['page']) ? $_GET['page'] : 'beranda';
$materi_edit = null; 
$quiz_edit = null;
$announcement_edit = null;
$assignment_edit = null; // Tambahkan ini untuk data edit tugas
$quiz_id_manage_soal = null;
$quiz_info_for_soal = null; 
$question_edit_data = null; 

if ($page === 'edit_materi' && isset($_GET['id'])) {
    $id_edit = intval($_GET['id']);
    $stmt_edit_data = $conn->prepare("SELECT * FROM materials WHERE id = ? AND teacher_id = ?");
    if($stmt_edit_data){ $stmt_edit_data->bind_param("ii", $id_edit, $guru_id); $stmt_edit_data->execute(); $materi_edit = $stmt_edit_data->get_result()->fetch_assoc(); $stmt_edit_data->close(); if(!$materi_edit){ $_SESSION['flash_error'] = "Materi tidak ditemukan."; header("Location: dashboard_guru.php?page=lihat_materi"); exit();}} else { $_SESSION['flash_error'] = "Gagal siapkan edit materi."; header("Location: dashboard_guru.php?page=lihat_materi"); exit();}
} elseif ($page === 'edit_tugas' && isset($_GET['id'])) { // Tambahkan blok ini
    $id_tugas_edit = intval($_GET['id']);
    $stmt_tugas_data = $conn->prepare("SELECT * FROM assignments WHERE id = ? AND teacher_id = ?");
    if($stmt_tugas_data){ $stmt_tugas_data->bind_param("ii", $id_tugas_edit, $guru_id); $stmt_tugas_data->execute(); $assignment_edit = $stmt_tugas_data->get_result()->fetch_assoc(); $stmt_tugas_data->close(); if(!$assignment_edit){ $_SESSION['flash_error'] = "Tugas tidak ditemukan."; header("Location: dashboard_guru.php?page=lihat_tugas"); exit();}} else { $_SESSION['flash_error'] = "Gagal siapkan edit tugas."; header("Location: dashboard_guru.php?page=lihat_tugas"); exit();}
}
 elseif ($page === 'edit_kuis' && isset($_GET['id'])) {
    $id_kuis_edit = intval($_GET['id']);
    $stmt_kuis_data = $conn->prepare("SELECT * FROM quizzes WHERE id = ? AND teacher_id = ?");
    if($stmt_kuis_data){ $stmt_kuis_data->bind_param("ii", $id_kuis_edit, $guru_id); $stmt_kuis_data->execute(); $quiz_edit = $stmt_kuis_data->get_result()->fetch_assoc(); $stmt_kuis_data->close(); if(!$quiz_edit){ $_SESSION['flash_error'] = "Kuis tidak ditemukan."; header("Location: dashboard_guru.php?page=lihat_kuis"); exit();}} else { $_SESSION['flash_error'] = "Gagal siapkan edit kuis."; header("Location: dashboard_guru.php?page=lihat_kuis"); exit();}
} elseif ($page === 'kelola_soal_kuis' && isset($_GET['quiz_id'])) {
    $quiz_id_manage_soal = intval($_GET['quiz_id']);
    $stmt_quiz_info = $conn->prepare("SELECT id, title FROM quizzes WHERE id = ? AND teacher_id = ?");
     if($stmt_quiz_info){ $stmt_quiz_info->bind_param("ii", $quiz_id_manage_soal, $guru_id); $stmt_quiz_info->execute(); $quiz_info_for_soal = $stmt_quiz_info->get_result()->fetch_assoc(); $stmt_quiz_info->close(); if(!$quiz_info_for_soal){ $_SESSION['flash_error'] = "Kuis tidak ditemukan."; header("Location: dashboard_guru.php?page=lihat_kuis"); exit();}} else { $_SESSION['flash_error'] = "Gagal siapkan info kuis."; header("Location: dashboard_guru.php?page=lihat_kuis"); exit();}
    if(isset($_GET['action']) && $_GET['action'] == 'edit_soal' && isset($_GET['question_id'])){
        $question_id_to_edit = intval($_GET['question_id']);
        $stmt_q_edit = $conn->prepare("SELECT qq.id as q_id, qq.question_text, qo.id as opt_id, qo.option_text, qo.is_correct FROM quiz_questions qq LEFT JOIN quiz_options qo ON qq.id = qo.question_id WHERE qq.id = ? AND qq.quiz_id = ? ORDER BY qo.id ASC");
        if($stmt_q_edit){
            $stmt_q_edit->bind_param("ii", $question_id_to_edit, $quiz_id_manage_soal);
            $stmt_q_edit->execute();
            $result_q_edit = $stmt_q_edit->get_result();
            $temp_question_data = null;
            while($row_qe = $result_q_edit->fetch_assoc()){
                if(!$temp_question_data){
                    $temp_question_data['q_id'] = $row_qe['q_id'];
                    $temp_question_data['question_text'] = $row_qe['question_text'];
                    $temp_question_data['options'] = [];
                }
                if($row_qe['opt_id']){
                     $temp_question_data['options'][] = ['id' => $row_qe['opt_id'], 'text' => $row_qe['option_text'], 'is_correct' => $row_qe['is_correct']];
                }
            }
            $question_edit_data = $temp_question_data;
            $stmt_q_edit->close();
        }
    }
} elseif ($page === 'edit_pengumuman' && isset($_GET['id'])) {
    $id_ann_edit = intval($_GET['id']);
    $stmt_ann_data = $conn->prepare("SELECT * FROM announcements WHERE id = ? AND teacher_id = ?");
     if($stmt_ann_data){ $stmt_ann_data->bind_param("ii", $id_ann_edit, $guru_id); $stmt_ann_data->execute(); $announcement_edit = $stmt_ann_data->get_result()->fetch_assoc(); $stmt_ann_data->close(); if(!$announcement_edit){ $_SESSION['flash_error'] = "Pengumuman tidak ditemukan."; header("Location: dashboard_guru.php?page=lihat_pengumuman"); exit();}} else { $_SESSION['flash_error'] = "Gagal siapkan edit pengumuman."; header("Location: dashboard_guru.php?page=lihat_pengumuman"); exit();}
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Guru - Belajar Ceria SD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide-static@latest/dist/lucide.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrious/4.0.2/qrious.min.js"></script> <!-- QRious Library -->
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; /* gray-100 */ }
        .top-navbar { background-color: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1); z-index: 50; }
        .sidebar { background-color: #4f46e5; /* indigo-600 */ min-height: calc(100vh - 4rem); margin-top: 4rem; }
        .sidebar-link { transition: background-color 0.2s ease-in-out, color 0.2s ease-in-out; }
        .sidebar-link:hover { background-color: #6366f1; /* indigo-500 */ color: #e0e7ff; /* indigo-100 */ }
        .sidebar-link.active { background-color: #3730a3; /* indigo-800 */ color: #ffffff; font-weight: 600; }
        .content-card { background-color: white; border-radius: 0.75rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06); }
        .form-input, .form-select, .form-textarea { border-radius: 0.375rem; border: 1px solid #d1d5db; padding: 0.5rem 0.75rem; width: 100%; }
        .form-input:focus, .form-select:focus, .form-textarea:focus { outline: 2px solid transparent; outline-offset: 2px; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.3); }
        .form-radio { appearance: none; border-radius: 50%; width: 1em; height: 1em; border: 2px solid #d1d5db; transition: border-color 0.2s; position: relative; cursor: pointer; }
        .form-radio:checked { border-color: #4f46e5; }
        .form-radio:checked::before { content: ''; display: block; width: 0.5em; height: 0.5em; border-radius: 50%; background-color: #4f46e5; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); }
        .btn { padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; transition: background-color 0.2s; display: inline-flex; align-items: center; }
        .btn-primary { background-color: #4f46e5; color: white; }
        .btn-primary:hover { background-color: #4338ca; }
        .btn-success { background-color: #10b981; color: white; } 
        .btn-success:hover { background-color: #059669; } 
        .btn-danger { background-color: #ef4444; color: white; }
        .btn-danger:hover { background-color: #dc2626; }
        .btn-warning { background-color: #f59e0b; color: white; }
        .btn-warning:hover { background-color: #d97706; }
        .table-action-btn { font-size: 0.75rem; padding: 0.25rem 0.5rem; }
        .main-content-area { margin-top: 4rem; }
        @media print {
            body { background-color: white !important; font-family: 'Times New Roman', Times, serif; color: black; }
            .top-navbar, .sidebar, .btn, .no-print { display: none !important; }
            .main-content-area { margin-left: 0 !important; margin-top: 0 !important; padding: 0 !important; width: 100% !important; }
            .content-card { box-shadow: none !important; border: 1px solid #ccc !important; padding: 1rem !important; border-radius: 0 !important; }
            table { width: 100% !important; border-collapse: collapse !important; font-size: 10pt !important; }
            table th, table td { border: 1px solid #666 !important; padding: 4px 6px !important; color: black !important; background-color: white !important; }
            table thead th { background-color: #eee !important; font-weight: bold; }
            a { text-decoration: none; color: black; }
            .print-header { display: block !important; text-align: center; margin-bottom: 20px; }
            .print-header h1 { font-size: 16pt; margin-bottom: 5px; }
            .print-header p { font-size: 10pt; margin-bottom: 2px; }
        }
        .print-header { display: none; }
        /* Modal Styles */
        .modal {
            display: none; /* Hidden by default */
            position: fixed; /* Stay in place */
            z-index: 100; /* Sit on top */
            left: 0;
            top: 0;
            width: 100%; /* Full width */
            height: 100%; /* Full height */
            overflow: auto; /* Enable scroll if needed */
            background-color: rgb(0,0,0); /* Fallback color */
            background-color: rgba(0,0,0,0.4); /* Black w/ opacity */
            padding-top: 60px;
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 20px;
            border: 1px solid #888;
            width: 80%;
            max-width: 400px;
            border-radius: 0.5rem;
            text-align: center;
            box-shadow: 0 4px 8px 0 rgba(0,0,0,0.2),0 6px 20px 0 rgba(0,0,0,0.19);
        }
        .modal-content .icon {
            margin: 0 auto 1rem auto;
            width: 48px; /* w-12 */
            height: 48px; /* h-12 */
            color: #10b981; /* text-green-500 */
        }
    </style>
</head>
<body class="flex flex-col">

    <!-- Top Navbar -->
    <nav class="top-navbar fixed w-full h-16 flex items-center justify-between px-6 bg-white">
        <div class="flex items-center space-x-3">
            <img src="logo.png" alt="Logo Sekolah" class="h-10 w-10"> 
            <span class="text-xl font-bold text-indigo-700">Belajar Ceria SD - Dashboard Guru</span>
        </div>
        <div class="flex items-center space-x-4">
            <span class="text-sm text-slate-600 hidden sm:block">Halo, <?php echo htmlspecialchars($nama_guru); ?>!</span>
            <a href="dashboard_guru.php?action=logout" class="btn btn-danger text-xs py-2 px-3">
                <i data-lucide="log-out" class="w-4 h-4 mr-1"></i>Logout
            </a>
        </div>
    </nav>

    <div class="flex flex-1">
        <!-- Sidebar -->
        <aside class="sidebar w-64 text-white p-6 space-y-4 fixed top-0 left-0 h-full shadow-lg overflow-y-auto">
            <div class="text-center mb-6 pt-16"></div>
            <div class="text-center border-t border-b border-indigo-500 py-3">
                <i data-lucide="user-circle-2" class="w-12 h-12 mx-auto mb-1 text-indigo-200"></i>
                <h2 class="text-md font-semibold"><?php echo htmlspecialchars($nama_guru); ?></h2>
                <p class="text-xs text-indigo-200">Guru Kelas <?php echo htmlspecialchars($kelas_ajar); ?></p>
            </div>
            <nav class="space-y-1">
                <a href="dashboard_guru.php?page=beranda" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'beranda') ? 'active' : ''; ?>">
                    <i data-lucide="home" class="w-5 h-5"></i><span>Beranda (Absensi)</span>
                </a>
                <a href="dashboard_guru.php?page=riwayat_absensi" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'riwayat_absensi') ? 'active' : ''; ?>">
                    <i data-lucide="calendar-clock" class="w-5 h-5"></i><span>Riwayat Absensi</span>
                </a>
                <a href="dashboard_guru.php?page=buat_materi" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'buat_materi' || $page === 'edit_materi') ? 'active' : ''; ?>">
                    <i data-lucide="book-plus" class="w-5 h-5"></i><span>Buat/Edit Materi</span>
                </a>
                <a href="dashboard_guru.php?page=lihat_materi" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'lihat_materi') ? 'active' : ''; ?>">
                    <i data-lucide="library" class="w-5 h-5"></i><span>Lihat Materi</span>
                </a>
                <a href="dashboard_guru.php?page=buat_tugas" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'buat_tugas' || $page === 'edit_tugas') ? 'active' : ''; ?>">
                    <i data-lucide="clipboard-plus" class="w-5 h-5"></i><span>Buat/Edit Tugas</span>
                </a>
                 <a href="dashboard_guru.php?page=lihat_tugas" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'lihat_tugas') ? 'active' : ''; ?>">
                    <i data-lucide="clipboard-check" class="w-5 h-5"></i><span>Lihat Tugas</span>
                </a>
                <a href="dashboard_guru.php?page=buat_kuis" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'buat_kuis' || $page === 'edit_kuis' || $page === 'kelola_soal_kuis') ? 'active' : ''; ?>">
                    <i data-lucide="help-circle" class="w-5 h-5"></i><span>Buat/Edit Kuis</span>
                </a>
                <a href="dashboard_guru.php?page=lihat_kuis" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'lihat_kuis') ? 'active' : ''; ?>">
                    <i data-lucide="list-checks" class="w-5 h-5"></i><span>Lihat Kuis</span>
                </a>
                <a href="dashboard_guru.php?page=pengumuman" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'pengumuman' || $page === 'edit_pengumuman') ? 'active' : ''; ?>">
                    <i data-lucide="announcement" class="w-5 h-5"></i><span>Pengumuman</span>
                </a>
                 <a href="dashboard_guru.php?page=lihat_pengumuman" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'lihat_pengumuman') ? 'active' : ''; ?>">
                    <i data-lucide="newspaper" class="w-5 h-5"></i><span>Lihat Pengumuman</span>
                </a>
                 <a href="dashboard_guru.php?page=statistik_siswa" class="sidebar-link flex items-center space-x-3 px-3 py-2 rounded-md <?php echo ($page === 'statistik_siswa' || $page === 'detail_statistik_siswa') ? 'active' : ''; ?>">
                    <i data-lucide="line-chart" class="w-5 h-5"></i><span>Statistik Siswa</span>
                </a>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <main class="ml-64 flex-1 p-6 md:p-8 overflow-y-auto main-content-area">
            <?php if (!empty($success_message)): ?>
                <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-md shadow-md no-print" role="alert">
                    <p class="font-bold">Sukses</p>
                    <p><?php echo htmlspecialchars($success_message); ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($error_message)): ?>
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-md shadow-md no-print" role="alert">
                    <p class="font-bold">Error</p>
                    <p><?php echo htmlspecialchars($error_message); ?></p>
                </div>
            <?php endif; ?>

            <div class="content-card p-6">
                <?php
                switch ($page) {
                    case 'buat_materi': 
                        $is_edit_mode = false; 
                        $form_action_url = htmlspecialchars($_SERVER["PHP_SELF"]) . "?page=buat_materi";
                        ?>
                        <h1 class="text-2xl font-semibold text-slate-800 mb-6 flex items-center"><i data-lucide="file-plus-2" class="w-7 h-7 mr-2 text-indigo-600"></i>Buat Materi Baru</h1>
                        <form method="POST" action="<?php echo $form_action_url; ?>" enctype="multipart/form-data" class="space-y-6">
                            <input type="hidden" name="hidden_barcode_data_url_materi" id="hidden_barcode_data_url_materi">
                            <div>
                                <label for="judul_materi" class="block text-sm font-medium text-slate-700 mb-1">Judul Materi <span class="text-red-500">*</span></label>
                                <input type="text" name="judul_materi" id="judul_materi" required class="form-input w-full" placeholder="Contoh: Pengenalan Angka 1-10">
                            </div>
                            <div>
                                <label for="deskripsi_materi" class="block text-sm font-medium text-slate-700 mb-1">Deskripsi / Konten Materi</label>
                                <textarea name="deskripsi_materi" id="deskripsi_materi" rows="6" class="form-textarea w-full" placeholder="Jelaskan isi materi..."></textarea>
                            </div>
                            <div>
                                <label for="kategori_materi" class="block text-sm font-medium text-slate-700 mb-1">Pelajaran (Kategori) <span class="text-red-500">*</span></label>
                                <select name="kategori_materi" id="kategori_materi" required class="form-select w-full">
                                    <option value="">Pilih Pelajaran</option>
                                    <option value="Matematika">Matematika</option>
                                    <option value="IPA">IPA</option>
                                    <option value="Bahasa Indonesia">Bahasa Indonesia</option>
                                    <option value="Lainnya">Lainnya</option>
                                </select>
                            </div>
                             <div>
                                <label for="link_for_barcode_materi" class="block text-sm font-medium text-slate-700 mb-1">Link untuk Barcode (Video YouTube, Game Edukasi, dll.)</label>
                                <div class="flex items-center space-x-2">
                                    <input type="url" name="link_for_barcode_materi" id="link_for_barcode_materi" class="form-input flex-grow" placeholder="https://www.youtube.com/watch?v=...">
                                    <button type="button" id="generate_barcode_materi_btn" class="btn btn-primary bg-teal-500 hover:bg-teal-600 text-sm py-2 px-3 whitespace-nowrap">
                                        <i data-lucide="qr-code" class="w-4 h-4 mr-1"></i>Generate
                                    </button>
                                </div>
                                <div class="mt-2">
                                    <img id="barcode_preview_materi_img" src="https://placehold.co/128x128/e2e8f0/94a3b8?text=Pratinjau+Barcode" alt="Pratinjau Barcode Materi" class="border rounded h-32 w-32 object-contain">
                                </div>
                            </div>
                            <div>
                                <label for="barcode_image" class="block text-sm font-medium text-slate-700 mb-1">Atau Unggah Gambar Barcode Custom (Opsional)</label>
                                <input type="file" name="barcode_image" id="barcode_image" accept="image/*" class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-pink-50 file:text-pink-700 hover:file:bg-pink-100">
                                <p class="text-xs text-slate-500 mt-1">Jika link di atas diisi dan barcode digenerate, barcode dari link akan lebih diprioritaskan daripada file upload ini.</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Kelas Target</label>
                                <input type="text" readonly value="Kelas <?php echo htmlspecialchars($kelas_ajar); ?>" class="form-input w-full bg-slate-100 cursor-not-allowed">
                            </div>
                            <div>
                                <label for="material_files" class="block text-sm font-medium text-slate-700 mb-1">Unggah File Materi (Gambar, Video, PDF, dll. - bisa lebih dari satu)</label>
                                <input type="file" name="material_files[]" id="material_files" multiple class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                <p class="mt-1 text-xs text-slate-500">Anda bisa memilih beberapa file sekaligus.</p>
                            </div>
                            <div>
                                <button type="submit" name="submit_materi" class="btn btn-primary">
                                    <i data-lucide="plus-circle" class="w-4 h-4 mr-2"></i>Simpan Materi
                                </button>
                            </div>
                        </form>
                        <?php
                        break;
                    case 'edit_materi': 
                        if ($materi_edit) {
                            $is_edit_mode = true; 
                            $form_action_url = htmlspecialchars($_SERVER["PHP_SELF"]) . "?page=edit_materi&id=" . $materi_edit['id'];
                            // Ambil link_for_barcode jika ada (perlu dimodifikasi cara penyimpanannya jika ingin diedit, atau selalu generate ulang)
                            // Untuk saat ini, kita anggap link_for_barcode tidak disimpan, jadi user harus input ulang jika ingin generate barcode baru dari link saat edit.
                            $link_barcode_value_edit = ''; // Kosongkan, user input ulang jika mau generate baru
                            ?>
                            <h1 class="text-2xl font-semibold text-slate-800 mb-6 flex items-center"><i data-lucide="edit" class="w-7 h-7 mr-2 text-indigo-600"></i>Edit Materi</h1>
                            <form method="POST" action="<?php echo $form_action_url; ?>" enctype="multipart/form-data" class="space-y-6">
                                <input type="hidden" name="material_id" value="<?php echo htmlspecialchars($materi_edit['id']); ?>">
                                <input type="hidden" name="hidden_barcode_data_url_materi" id="hidden_barcode_data_url_materi">
                                <div>
                                    <label for="judul_materi" class="block text-sm font-medium text-slate-700 mb-1">Judul Materi <span class="text-red-500">*</span></label>
                                    <input type="text" name="judul_materi" id="judul_materi" required class="form-input w-full" value="<?php echo htmlspecialchars($materi_edit['title']); ?>">
                                </div>
                                <div>
                                    <label for="deskripsi_materi" class="block text-sm font-medium text-slate-700 mb-1">Deskripsi / Konten Materi</label>
                                    <textarea name="deskripsi_materi" id="deskripsi_materi" rows="6" class="form-textarea w-full"><?php echo htmlspecialchars($materi_edit['description']); ?></textarea>
                                </div>
                                <div>
                                    <label for="kategori_materi" class="block text-sm font-medium text-slate-700 mb-1">Pelajaran (Kategori) <span class="text-red-500">*</span></label>
                                    <select name="kategori_materi" id="kategori_materi" required class="form-select w-full">
                                        <option value="">Pilih Pelajaran</option>
                                        <option value="Matematika" <?php echo ($materi_edit['category'] == 'Matematika') ? 'selected' : ''; ?>>Matematika</option>
                                        <option value="IPA" <?php echo ($materi_edit['category'] == 'IPA') ? 'selected' : ''; ?>>IPA</option>
                                        <option value="Bahasa Indonesia" <?php echo ($materi_edit['category'] == 'Bahasa Indonesia') ? 'selected' : ''; ?>>Bahasa Indonesia</option>
                                        <option value="Lainnya" <?php echo ($materi_edit['category'] == 'Lainnya') ? 'selected' : ''; ?>>Lainnya</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="link_for_barcode_materi_edit" class="block text-sm font-medium text-slate-700 mb-1">Link untuk Barcode Baru (Opsional, akan mengganti barcode lama jika digenerate)</label>
                                    <div class="flex items-center space-x-2">
                                        <input type="url" name="link_for_barcode_materi" id="link_for_barcode_materi_edit" class="form-input flex-grow" placeholder="https://www.youtube.com/watch?v=..." value="<?php echo $link_barcode_value_edit; ?>">
                                        <button type="button" id="generate_barcode_materi_btn_edit" class="btn btn-primary bg-teal-500 hover:bg-teal-600 text-sm py-2 px-3 whitespace-nowrap">
                                            <i data-lucide="qr-code" class="w-4 h-4 mr-1"></i>Generate
                                        </button>
                                    </div>
                                    <div class="mt-2">
                                        <p class="text-sm font-medium text-slate-700 mb-1">Pratinjau Barcode Baru / Barcode Saat Ini:</p>
                                        <?php 
                                        $barcode_display_path = !empty($materi_edit['barcode_image_path']) && file_exists($materi_edit['barcode_image_path']) 
                                                            ? htmlspecialchars($materi_edit['barcode_image_path']) 
                                                            : 'https://placehold.co/128x128/e2e8f0/94a3b8?text=Barcode';
                                        ?>
                                        <img id="barcode_preview_materi_img_edit" src="<?php echo $barcode_display_path; ?>" alt="Pratinjau Barcode Materi" class="border rounded h-32 w-32 object-contain">
                                    </div>
                                </div>
                                <div>
                                    <label for="barcode_image_edit" class="block text-sm font-medium text-slate-700 mb-1">Atau Unggah Gambar Barcode Custom Baru (Opsional, akan mengganti yang lama)</label>
                                    <input type="file" name="barcode_image" id="barcode_image_edit" accept="image/*" class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-pink-50 file:text-pink-700 hover:file:bg-pink-100">
                                     <p class="text-xs text-slate-500 mt-1">Jika link di atas diisi dan barcode digenerate, itu akan diprioritaskan.</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1">Kelas Target</label>
                                    <input type="text" readonly value="Kelas <?php echo htmlspecialchars($kelas_ajar); ?>" class="form-input w-full bg-slate-100 cursor-not-allowed">
                                </div>
                                <div>
                                    <label for="material_files" class="block text-sm font-medium text-slate-700 mb-1">Unggah File Materi Baru (Opsional, akan mengganti yang lama)</label>
                                    <input type="file" name="material_files[]" id="material_files" multiple class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                    <p class="mt-1 text-xs text-slate-500">File yang ada akan diganti jika Anda mengunggah file baru.</p>
                                    <?php
                                        // ... (kode menampilkan file saat ini seperti sebelumnya) ...
                                        $stmt_files_edit = $conn->prepare("SELECT id, file_name, file_path FROM material_files WHERE material_id = ?");
                                        if ($stmt_files_edit) {
                                            $stmt_files_edit->bind_param("i", $materi_edit['id']);
                                            $stmt_files_edit->execute();
                                            $result_files_edit = $stmt_files_edit->get_result();
                                            if ($result_files_edit->num_rows > 0) {
                                                echo '<p class="mt-2 text-sm font-medium text-slate-700">File saat ini:</p><ul class="list-disc list-inside text-sm text-slate-600">';
                                                while($file_row = $result_files_edit->fetch_assoc()){
                                                    echo '<li>' . htmlspecialchars($file_row['file_name']) . ' (<a href="' . htmlspecialchars($file_row['file_path']) . '" target="_blank" class="text-indigo-600 hover:underline">Lihat</a>)</li>';
                                                }
                                                echo '</ul>';
                                            } else { echo '<p class="mt-2 text-sm text-slate-500">Belum ada file materi terunggah.</p>'; }
                                            $stmt_files_edit->close();
                                        }
                                    ?>
                                </div>
                                <div>
                                    <button type="submit" name="update_materi" class="btn btn-primary">
                                        <i data-lucide="save" class="w-4 h-4 mr-2"></i>Simpan Perubahan
                                    </button>
                                    <a href="dashboard_guru.php?page=lihat_materi" class="ml-3 text-sm text-slate-600 hover:text-slate-800">Batal</a>
                                </div>
                            </form>
                            <?php
                        } else {
                            echo '<p class="text-red-500">Materi yang akan diedit tidak ditemukan.</p>';
                        }
                        break;
                    case 'lihat_materi':
                        ?>
                        <div class="flex justify-between items-center mb-6">
                            <h1 class="text-2xl font-semibold text-slate-800 flex items-center"><i data-lucide="list-ordered" class="w-7 h-7 mr-2 text-indigo-600"></i>Daftar Materi Saya</h1>
                            <a href="dashboard_guru.php?page=buat_materi" class="btn btn-primary">
                                <i data-lucide="plus-circle" class="w-4 h-4 mr-2"></i>
                                Buat Materi Baru
                            </a>
                        </div>
                        <?php
                        $stmt_lihat = $conn->prepare("SELECT m.id, m.title, m.category, DATE_FORMAT(m.created_at, '%d %M %Y') as tgl_buat, m.barcode_image_path FROM materials m WHERE m.teacher_id = ? ORDER BY m.created_at DESC");
                        if ($stmt_lihat) {
                            $stmt_lihat->bind_param("i", $guru_id);
                            $stmt_lihat->execute();
                            $result_lihat = $stmt_lihat->get_result();
                            if ($result_lihat->num_rows > 0) {
                                echo '<div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200"><thead class="bg-gray-50"><tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Judul</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kategori</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tgl Dibuat</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Barcode</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                                      </tr></thead><tbody class="bg-white divide-y divide-gray-200">';
                                while ($row = $result_lihat->fetch_assoc()) {
                                    echo '<tr><td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">' . htmlspecialchars($row['title']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . htmlspecialchars($row['category']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . htmlspecialchars($row['tgl_buat']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">';
                                    if (!empty($row['barcode_image_path']) && file_exists($row['barcode_image_path'])) {
                                        echo '<img src="' . htmlspecialchars($row['barcode_image_path']) . '?t='.time().'" alt="Barcode Materi" class="h-16 w-16 object-contain mx-auto">'; // Tambah ?t=time() untuk cache busting
                                    } else { echo 'N/A'; }
                                    echo '</td><td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-1">
                                            <a href="dashboard_guru.php?page=edit_materi&id=' . $row['id'] . '" class="btn btn-warning table-action-btn"><i data-lucide="edit-3" class="w-3 h-3 mr-1"></i>Edit</a>
                                            <a href="dashboard_guru.php?action=hapus_materi&id=' . $row['id'] . '" onclick="return confirm(\'Yakin hapus materi ini beserta semua file dan barcodenya?\')" class="btn btn-danger table-action-btn"><i data-lucide="trash-2" class="w-3 h-3 mr-1"></i>Hapus</a>
                                          </td></tr>';
                                }
                                echo '</tbody></table></div>';
                            } else {
                                echo '<div class="text-center py-10"><i data-lucide="folder-open" class="w-16 h-16 mx-auto text-slate-400 mb-4"></i><p class="text-slate-600 mb-4">Anda belum membuat materi apapun.</p></div>';
                            }
                            $stmt_lihat->close();
                        } else { echo '<p class="text-red-500">Gagal memuat daftar materi.</p>'; }
                        break;
                    case 'buat_tugas':
                    case 'edit_tugas':
                        $is_tugas_edit_mode = ($page === 'edit_tugas' && isset($assignment_edit));
                        $form_action_url_tugas = htmlspecialchars($_SERVER["PHP_SELF"]) . "?page=" . ($is_tugas_edit_mode ? 'edit_tugas&id='.$assignment_edit['id'] : 'buat_tugas');
                        $judul_form_tugas = $is_tugas_edit_mode ? 'Edit Tugas' : 'Buat Tugas Baru';
                        $icon_form_tugas = $is_tugas_edit_mode ? 'edit' : 'clipboard-plus';

                        $val_judul_tugas = $is_tugas_edit_mode ? $assignment_edit['title'] : '';
                        $val_deskripsi_tugas = $is_tugas_edit_mode ? $assignment_edit['description'] : '';
                        $val_deadline_tugas = $is_tugas_edit_mode ? $assignment_edit['due_date'] : '';
                        $val_link_gdrive = $is_tugas_edit_mode ? $assignment_edit['google_drive_link'] : '';
                        $val_barcode_path_tugas = $is_tugas_edit_mode && !empty($assignment_edit['barcode_image_path']) && file_exists($assignment_edit['barcode_image_path']) ? htmlspecialchars($assignment_edit['barcode_image_path']) : 'https://placehold.co/128x128/e2e8f0/94a3b8?text=Pratinjau+Barcode';
                        ?>
                        <h1 class="text-2xl font-semibold text-slate-800 mb-6 flex items-center"><i data-lucide="<?php echo $icon_form_tugas; ?>" class="w-7 h-7 mr-2 text-indigo-600"></i><?php echo $judul_form_tugas; ?></h1>
                        <form method="POST" action="<?php echo $form_action_url_tugas; ?>" class="space-y-6">
                            <?php if ($is_tugas_edit_mode): ?>
                                <input type="hidden" name="assignment_id" value="<?php echo htmlspecialchars($assignment_edit['id']); ?>">
                            <?php endif; ?>
                            <input type="hidden" name="hidden_barcode_data_url_tugas" id="hidden_barcode_data_url_tugas">
                            <div>
                                <label for="judul_tugas" class="block text-sm font-medium text-slate-700 mb-1">Judul Tugas <span class="text-red-500">*</span></label>
                                <input type="text" name="judul_tugas" id="judul_tugas" required class="form-input" placeholder="Contoh: Latihan Soal Bab 1" value="<?php echo htmlspecialchars($val_judul_tugas); ?>">
                            </div>
                            <div>
                                <label for="deskripsi_tugas" class="block text-sm font-medium text-slate-700 mb-1">Deskripsi/Instruksi Tugas</label>
                                <textarea name="deskripsi_tugas" id="deskripsi_tugas" rows="5" class="form-textarea" placeholder="Jelaskan detail tugas di sini..."><?php echo htmlspecialchars($val_deskripsi_tugas); ?></textarea>
                            </div>
                            <div>
                                <label for="deadline_tugas" class="block text-sm font-medium text-slate-700 mb-1">Batas Waktu Pengumpulan (Opsional)</label>
                                <input type="datetime-local" name="deadline_tugas" id="deadline_tugas" class="form-input" value="<?php echo htmlspecialchars($val_deadline_tugas); ?>">
                            </div>
                            <div>
                                <label for="link_gdrive" class="block text-sm font-medium text-slate-700 mb-1">Link Google Drive Tempat Pengumpulan (Opsional)</label>
                                <input type="url" name="link_gdrive" id="link_gdrive" class="form-input" placeholder="https://docs.google.com/forms/..." value="<?php echo htmlspecialchars($val_link_gdrive); ?>">
                            </div>
                             <div>
                                <label for="link_for_barcode_tugas" class="block text-sm font-medium text-slate-700 mb-1">Link untuk Barcode (Opsional)</label>
                                <div class="flex items-center space-x-2">
                                    <input type="url" name="link_for_barcode_tugas" id="link_for_barcode_tugas" class="form-input flex-grow" placeholder="https://www.example.com/game">
                                    <button type="button" id="generate_barcode_tugas_btn" class="btn btn-primary bg-teal-500 hover:bg-teal-600 text-sm py-2 px-3 whitespace-nowrap">
                                        <i data-lucide="qr-code" class="w-4 h-4 mr-1"></i>Generate
                                    </button>
                                </div>
                                <div class="mt-2">
                                     <img id="barcode_preview_tugas_img" src="<?php echo $val_barcode_path_tugas; ?>" alt="Pratinjau Barcode Tugas" class="border rounded h-32 w-32 object-contain">
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Kelas Target</label>
                                <input type="text" readonly value="Kelas <?php echo htmlspecialchars($kelas_ajar); ?>" class="form-input bg-slate-100 cursor-not-allowed">
                            </div>
                            <div>
                                <button type="submit" name="<?php echo $is_tugas_edit_mode ? 'update_tugas' : 'submit_tugas'; ?>" class="btn btn-primary">
                                    <i data-lucide="<?php echo $is_tugas_edit_mode ? 'save' : 'plus-circle'; ?>" class="w-4 h-4 mr-2"></i><?php echo $is_tugas_edit_mode ? 'Simpan Perubahan' : 'Buat Tugas'; ?>
                                </button>
                                <?php if ($is_tugas_edit_mode): ?>
                                    <a href="dashboard_guru.php?page=lihat_tugas" class="ml-3 text-sm text-slate-600 hover:text-slate-800">Batal</a>
                                <?php endif; ?>
                            </div>
                        </form>
                        <?php
                        break;
                    case 'lihat_tugas':
                        ?>
                        <div class="flex justify-between items-center mb-6">
                            <h1 class="text-2xl font-semibold text-slate-800 flex items-center"><i data-lucide="clipboard-list" class="w-7 h-7 mr-2 text-indigo-600"></i>Daftar Tugas Saya</h1>
                            <a href="dashboard_guru.php?page=buat_tugas" class="btn btn-primary">
                                <i data-lucide="plus-circle" class="w-4 h-4 mr-2"></i>Buat Tugas Baru
                            </a>
                        </div>
                        <?php
                        $stmt_lihat_tugas = $conn->prepare("SELECT id, title, DATE_FORMAT(due_date, '%d %M %Y %H:%i') as deadline, google_drive_link, barcode_image_path, DATE_FORMAT(created_at, '%d %M %Y') as tgl_buat FROM assignments WHERE teacher_id = ? ORDER BY created_at DESC");
                        if ($stmt_lihat_tugas) {
                            $stmt_lihat_tugas->bind_param("i", $guru_id);
                            $stmt_lihat_tugas->execute();
                            $result_lihat_tugas = $stmt_lihat_tugas->get_result();
                            if ($result_lihat_tugas->num_rows > 0) {
                                echo '<div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200"><thead class="bg-gray-50"><tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Judul</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Deadline</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Link GDrive</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Barcode</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tgl Dibuat</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                                      </tr></thead><tbody class="bg-white divide-y divide-gray-200">';
                                while ($row = $result_lihat_tugas->fetch_assoc()) {
                                    echo '<tr><td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">' . htmlspecialchars($row['title']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . ($row['deadline'] ? htmlspecialchars($row['deadline']) : 'N/A') . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">';
                                    if (!empty($row['google_drive_link'])) {
                                        echo '<a href="'.htmlspecialchars($row['google_drive_link']).'" target="_blank" class="text-indigo-600 hover:text-indigo-900">Kunjungi Link</a>';
                                    } else { echo 'N/A'; }
                                    echo '</td><td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">';
                                    if (!empty($row['barcode_image_path']) && file_exists($row['barcode_image_path'])) {
                                        echo '<img src="' . htmlspecialchars($row['barcode_image_path']) . '?t='.time().'" alt="Barcode Tugas" class="h-16 w-16 object-contain mx-auto">';
                                    } else { echo 'N/A'; }
                                    echo '</td><td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . htmlspecialchars($row['tgl_buat']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-1">
                                            <a href="dashboard_guru.php?page=edit_tugas&id=' . $row['id'] . '" class="btn btn-warning table-action-btn"><i data-lucide="edit-3" class="w-3 h-3 mr-1"></i>Edit</a>
                                            <a href="dashboard_guru.php?action=hapus_tugas&id=' . $row['id'] . '" onclick="return confirm(\'Yakin hapus tugas ini beserta barcodenya?\')" class="btn btn-danger table-action-btn"><i data-lucide="trash-2" class="w-3 h-3 mr-1"></i>Hapus</a>
                                          </td></tr>';
                                }
                                echo '</tbody></table></div>';
                            } else { echo '<p class="text-slate-600">Anda belum membuat tugas apapun.</p>'; }
                            $stmt_lihat_tugas->close();
                        } else { echo '<p class="text-red-500">Gagal memuat daftar tugas.</p>'; }
                        break;
                    // ... (kasus lainnya tetap sama) ...
                    case 'buat_kuis':
                    case 'edit_kuis':
                        $is_kuis_edit_mode = ($page === 'edit_kuis' && isset($quiz_edit));
                        ?>
                        <h1 class="text-2xl font-semibold text-slate-800 mb-6 flex items-center"><i data-lucide="file-signature" class="w-7 h-7 mr-2 text-indigo-600"></i><?php echo $is_kuis_edit_mode ? 'Edit Detail Kuis' : 'Buat Kuis Baru'; ?></h1>
                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?page=<?php echo $is_kuis_edit_mode ? 'edit_kuis&id='.$quiz_edit['id'] : 'buat_kuis'; ?>" class="space-y-6">
                            <?php if ($is_kuis_edit_mode): ?>
                                <input type="hidden" name="quiz_id" value="<?php echo htmlspecialchars($quiz_edit['id']); ?>">
                            <?php endif; ?>
                            <div>
                                <label for="judul_kuis" class="block text-sm font-medium text-slate-700 mb-1">Judul Kuis <span class="text-red-500">*</span></label>
                                <input type="text" name="judul_kuis" id="judul_kuis" required class="form-input" placeholder="Contoh: Kuis Bab Ekosistem" value="<?php echo $is_kuis_edit_mode ? htmlspecialchars($quiz_edit['title']) : ''; ?>">
                            </div>
                            <div>
                                <label for="deskripsi_kuis" class="block text-sm font-medium text-slate-700 mb-1">Deskripsi Kuis</label>
                                <textarea name="deskripsi_kuis" id="deskripsi_kuis" rows="4" class="form-textarea" placeholder="Instruksi singkat..."><?php echo $is_kuis_edit_mode ? htmlspecialchars($quiz_edit['description']) : ''; ?></textarea>
                            </div>
                            <div>
                                <label for="batas_waktu_kuis" class="block text-sm font-medium text-slate-700 mb-1">Batas Waktu (Menit, 0 jika tidak ada)</label>
                                <input type="number" name="batas_waktu_kuis" id="batas_waktu_kuis" min="0" class="form-input" value="<?php echo $is_kuis_edit_mode ? htmlspecialchars($quiz_edit['time_limit_minutes']) : '0'; ?>">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Target Kelas</label>
                                <input type="text" readonly value="Kelas <?php echo htmlspecialchars($kelas_ajar); ?>" class="form-input bg-slate-100 cursor-not-allowed">
                            </div>
                            <div class="flex space-x-4">
                                <button type="submit" name="simpan_kuis_draft" class="btn btn-primary">
                                    <i data-lucide="save" class="w-4 h-4 mr-2"></i>Simpan <?php echo $is_kuis_edit_mode ? 'Perubahan' : 'Kuis (Draft)'; ?>
                                </button>
                                <?php if (!$is_kuis_edit_mode || ($is_kuis_edit_mode && isset($quiz_edit['status']) && $quiz_edit['status'] == 'draft')): ?>
                                <button type="submit" name="simpan_dan_tambah_soal" class="btn btn-success">
                                    <i data-lucide="list-plus" class="w-4 h-4 mr-2"></i><?php echo $is_kuis_edit_mode ? 'Simpan & Kelola Soal' : 'Simpan & Tambah Soal'; ?>
                                </button>
                                <?php endif; ?>
                            </div>
                        </form>
                        <?php
                        break;
                    case 'kelola_soal_kuis':
                        if ($quiz_id_manage_soal && isset($quiz_info_for_soal)) {
                            ?>
                            <div class="mb-6 pb-4 border-b">
                                 <h1 class="text-2xl font-semibold text-slate-800 flex items-center"><i data-lucide="clipboard-edit" class="w-7 h-7 mr-2 text-indigo-600"></i>Kelola Soal untuk Kuis: <span class="text-indigo-600"><?php echo htmlspecialchars($quiz_info_for_soal['title']); ?></span></h1>
                                 <a href="dashboard_guru.php?page=lihat_kuis" class="text-sm text-indigo-600 hover:underline mt-1 inline-block"><i data-lucide="arrow-left" class="w-3 h-3 inline-block"></i> Kembali ke Daftar Kuis</a>
                            </div>

                            <?php if ($question_edit_data): ?>
                                <h2 class="text-xl font-semibold text-slate-700 mb-4 flex items-center"><i data-lucide="edit-2" class="w-5 h-5 mr-2 text-amber-600"></i>Edit Pertanyaan</h2>
                                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?page=kelola_soal_kuis&quiz_id=<?php echo $quiz_id_manage_soal; ?>" class="space-y-4 p-4 border rounded-md bg-yellow-50 mb-8">
                                    <input type="hidden" name="question_id_edit" value="<?php echo htmlspecialchars($question_edit_data['q_id']); ?>">
                                    <input type="hidden" name="quiz_id_for_edit" value="<?php echo $quiz_id_manage_soal; ?>">
                                    <div>
                                        <label for="question_text_edit" class="block text-sm font-medium text-slate-700 mb-1">Teks Pertanyaan <span class="text-red-500">*</span></label>
                                        <textarea name="question_text_edit" id="question_text_edit" rows="3" required class="form-textarea"><?php echo htmlspecialchars($question_edit_data['question_text']); ?></textarea>
                                    </div>
                                    <p class="text-sm font-medium text-slate-700">Pilihan Jawaban (Minimal 2, tandai yang benar):</p>
                                    <?php for ($i = 0; $i < 4; $i++): 
                                        $opt_data = isset($question_edit_data['options'][$i]) ? $question_edit_data['options'][$i] : ['id' => null, 'text' => '', 'is_correct' => false]; 
                                        $option_id_value = $opt_data['id'] ? $opt_data['id'] : 'new_'.$i; 
                                    ?>
                                        <div class="flex items-center space-x-3">
                                            <input type="hidden" name="option_ids_edit[]" value="<?php echo htmlspecialchars($opt_data['id']); ?>">
                                            <input type="radio" name="correct_option_edit" value="<?php echo htmlspecialchars($option_id_value); ?>" id="correct_opt_edit_<?php echo $quiz_id_manage_soal.'_'.$question_edit_data['q_id'].'_'.$i; ?>" class="form-radio h-4 w-4 text-indigo-600 border-gray-300 focus:ring-indigo-500" <?php if($opt_data['is_correct']) echo 'checked'; ?> >
                                            <label for="opt_text_edit_<?php echo $i; ?>" class="text-sm text-slate-700 sr-only">Pilihan <?php echo $i + 1; ?></label>
                                            <input type="text" name="options_edit[]" id="opt_text_edit_<?php echo $i; ?>" class="form-input flex-grow" placeholder="Teks Pilihan <?php echo $i + 1; ?>" value="<?php echo htmlspecialchars($opt_data['text']); ?>">
                                            <label for="correct_opt_edit_<?php echo $quiz_id_manage_soal.'_'.$question_edit_data['q_id'].'_'.$i; ?>" class="text-sm text-slate-600 cursor-pointer ml-1">Benar</label>
                                        </div>
                                    <?php endfor; ?>
                                    <div>
                                        <button type="submit" name="update_pertanyaan_kuis" class="btn btn-warning"><i data-lucide="save" class="w-4 h-4 mr-2"></i>Update Pertanyaan</button> 
                                        <a href="dashboard_guru.php?page=kelola_soal_kuis&quiz_id=<?php echo $quiz_id_manage_soal; ?>" class="ml-2 text-sm text-slate-600 hover:underline">Batal Edit</a>
                                    </div>
                                </form>
                            <?php else: ?>
                                <h2 class="text-xl font-semibold text-slate-700 mb-4 flex items-center"><i data-lucide="plus-circle" class="w-5 h-5 mr-2 text-green-600"></i>Tambah Pertanyaan Baru (Pilihan Ganda)</h2>
                                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?page=kelola_soal_kuis&quiz_id=<?php echo $quiz_id_manage_soal; ?>" class="space-y-4 p-4 border rounded-md bg-slate-50 mb-8">
                                    <input type="hidden" name="quiz_id_for_question" value="<?php echo $quiz_id_manage_soal; ?>">
                                    <div>
                                        <label for="question_text" class="block text-sm font-medium text-slate-700 mb-1">Teks Pertanyaan <span class="text-red-500">*</span></label>
                                        <textarea name="question_text" id="question_text" rows="3" required class="form-textarea"></textarea>
                                    </div>
                                    <p class="text-sm font-medium text-slate-700">Pilihan Jawaban (Minimal 2, tandai yang benar):</p>
                                    <?php for ($i = 0; $i < 4; $i++): ?>
                                    <div class="flex items-center space-x-3">
                                        <input type="radio" name="correct_option" value="<?php echo $i; ?>" id="correct_opt_<?php echo $quiz_id_manage_soal.'_new_'.$i; ?>" class="form-radio h-4 w-4 text-indigo-600 border-gray-300 focus:ring-indigo-500" <?php if($i==0) echo 'required';?>>
                                        <label for="opt_text_<?php echo $i; ?>" class="text-sm text-slate-700 sr-only">Pilihan <?php echo $i + 1; ?></label>
                                        <input type="text" name="options[]" id="opt_text_<?php echo $i; ?>" class="form-input flex-grow" placeholder="Teks Pilihan <?php echo $i + 1; ?><?php if($i<2) echo ' (Wajib)'; ?>">
                                        <label for="correct_opt_<?php echo $quiz_id_manage_soal.'_new_'.$i; ?>" class="text-sm text-slate-600 cursor-pointer ml-1">Benar</label>
                                    </div>
                                    <?php endfor; ?>
                                    <div>
                                        <button type="submit" name="tambah_pertanyaan_kuis" class="btn btn-success">
                                            <i data-lucide="plus" class="w-4 h-4 mr-2"></i>Tambah Pertanyaan Ini
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                            <h2 class="text-xl font-semibold text-slate-700 mb-4 mt-8 flex items-center"><i data-lucide="list" class="w-5 h-5 mr-2 text-indigo-600"></i>Daftar Pertanyaan Saat Ini</h2>
                            <?php
                            $stmt_questions = $conn->prepare("SELECT qq.id as q_id, qq.question_text, qo.id as opt_id, qo.option_text, qo.is_correct FROM quiz_questions qq LEFT JOIN quiz_options qo ON qq.id = qo.question_id WHERE qq.quiz_id = ? ORDER BY qq.id ASC, qo.id ASC");
                            if($stmt_questions){
                                $stmt_questions->bind_param("i", $quiz_id_manage_soal);
                                $stmt_questions->execute();
                                $result_questions = $stmt_questions->get_result();
                                $questions_array = [];
                                while($row_q = $result_questions->fetch_assoc()){
                                    $questions_array[$row_q['q_id']]['text'] = $row_q['question_text'];
                                    if (!isset($questions_array[$row_q['q_id']]['options'])) {
                                        $questions_array[$row_q['q_id']]['options'] = [];
                                    }
                                    if ($row_q['opt_id'] !== null) { 
                                        $questions_array[$row_q['q_id']]['options'][] = ['id' => $row_q['opt_id'], 'text' => $row_q['option_text'], 'is_correct' => $row_q['is_correct']];
                                    }
                                }
                                $stmt_questions->close();

                                if(!empty($questions_array)){
                                    echo '<div class="space-y-4">';
                                    $q_number = 1;
                                    foreach($questions_array as $q_id => $question_data){
                                        echo '<div class="p-3 border rounded-md bg-white shadow-sm">';
                                        echo '<div class="flex justify-between items-start">';
                                        echo '<p class="font-medium text-slate-700 flex-grow">'.$q_number.'. ' . htmlspecialchars($question_data['text']) . '</p>';
                                        echo '<div class="flex-shrink-0 space-x-1">'; 
                                        echo '<a href="dashboard_guru.php?page=kelola_soal_kuis&quiz_id='.$quiz_id_manage_soal.'&action=edit_soal&question_id='.$q_id.'" class="btn btn-warning table-action-btn text-xs p-1"><i data-lucide="edit-3" class="w-3 h-3"></i></a>';
                                        echo '<a href="dashboard_guru.php?action=hapus_soal_kuis&question_id='.$q_id.'&quiz_id='.$quiz_id_manage_soal.'" onclick="return confirm(\'Yakin hapus pertanyaan ini?\')" class="btn btn-danger table-action-btn text-xs p-1"><i data-lucide="trash-2" class="w-3 h-3"></i></a>';
                                        echo '</div></div>'; 
                                        if(!empty($question_data['options'])){
                                            echo '<ul class="list-disc list-inside ml-4 mt-1 text-sm">';
                                            foreach($question_data['options'] as $opt){
                                                echo '<li class="' . ($opt['is_correct'] ? 'text-green-600 font-semibold' : 'text-slate-600') . '">' . htmlspecialchars($opt['text']) . ($opt['is_correct'] ? ' (Benar)' : '') . '</li>';
                                            }
                                            echo '</ul>';
                                        } else {
                                             echo '<p class="text-slate-500 text-sm italic mt-1">Belum ada pilihan jawaban.</p>';
                                        }
                                        echo '</div>'; 
                                        $q_number++;
                                    }
                                    echo '</div>'; 
                                } else {
                                    echo '<p class="text-slate-500">Belum ada pertanyaan untuk kuis ini.</p>';
                                }
                            } else { echo '<p class="text-red-500">Gagal memuat pertanyaan kuis.</p>';}
                            ?>
                            <div class="mt-8">
                                 <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?page=lihat_kuis" class="inline"> 
                                    <input type="hidden" name="quiz_id_status" value="<?php echo $quiz_id_manage_soal; ?>">
                                    <input type="hidden" name="new_status" value="aktif"> 
                                    <button type="submit" name="update_status_kuis" class="btn btn-success">
                                        <i data-lucide="check-circle" class="w-4 h-4 mr-2"></i>Selesai & Aktifkan Kuis
                                    </button>
                                </form>
                            </div>
                            <?php
                        } else {
                            echo '<p class="text-red-500">Kuis tidak ditemukan atau ID tidak valid.</p>';
                        }
                        break;
                    case 'lihat_kuis':
                        ?>
                        <div class="flex justify-between items-center mb-6">
                            <h1 class="text-2xl font-semibold text-slate-800 flex items-center"><i data-lucide="list-checks" class="w-7 h-7 mr-2 text-indigo-600"></i>Daftar Kuis Saya</h1>
                            <a href="dashboard_guru.php?page=buat_kuis" class="btn btn-primary">
                                <i data-lucide="plus-circle" class="w-4 h-4 mr-2"></i>Buat Kuis Baru
                            </a>
                        </div>
                        <?php
                        $stmt_lihat_kuis = $conn->prepare("SELECT id, title, status, time_limit_minutes, DATE_FORMAT(created_at, '%d %M %Y') as tgl_buat FROM quizzes WHERE teacher_id = ? ORDER BY created_at DESC");
                        if ($stmt_lihat_kuis) {
                            $stmt_lihat_kuis->bind_param("i", $guru_id);
                            $stmt_lihat_kuis->execute();
                            $result_lihat_kuis = $stmt_lihat_kuis->get_result();
                            if ($result_lihat_kuis->num_rows > 0) {
                                echo '<div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200"><thead class="bg-gray-50"><tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Judul</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Batas Waktu</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tgl Dibuat</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                                      </tr></thead><tbody class="bg-white divide-y divide-gray-200">';
                                while ($row = $result_lihat_kuis->fetch_assoc()) {
                                    echo '<tr><td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">' . htmlspecialchars($row['title']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">';
                                    echo '<form method="POST" action="'.htmlspecialchars($_SERVER["PHP_SELF"]).'?page=lihat_kuis" class="inline-flex items-center">'; 
                                    echo '<input type="hidden" name="quiz_id_status" value="'.$row['id'].'">';
                                    echo '<select name="new_status" class="form-input form-input-sm py-1 px-2 text-xs mr-2" onchange="this.form.submit()">'; 
                                    echo '<option value="draft" '.($row['status'] == 'draft' ? 'selected' : '').'>Draft</option>';
                                    echo '<option value="aktif" '.($row['status'] == 'aktif' ? 'selected' : '').'>Aktif</option>';
                                    echo '<option value="nonaktif" '.($row['status'] == 'nonaktif' ? 'selected' : '').'>Nonaktif</option>';
                                    echo '</select>';
                                    echo '<input type="hidden" name="update_status_kuis" value="1">'; 
                                    echo '<noscript><button type="submit" class="btn btn-primary table-action-btn text-xs">Update</button></noscript>';
                                    echo '</form>';
                                    echo '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . ($row['time_limit_minutes'] > 0 ? htmlspecialchars($row['time_limit_minutes']) . ' menit' : 'Tidak ada') . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . htmlspecialchars($row['tgl_buat']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-1">
                                            <a href="dashboard_guru.php?page=kelola_soal_kuis&quiz_id=' . $row['id'] . '" class="btn btn-success table-action-btn bg-teal-500 hover:bg-teal-600"><i data-lucide="list-plus" class="w-3 h-3 mr-1"></i>Soal</a>
                                            <a href="dashboard_guru.php?page=edit_kuis&id=' . $row['id'] . '" class="btn btn-warning table-action-btn"><i data-lucide="edit-3" class="w-3 h-3 mr-1"></i>Edit</a>
                                            <a href="dashboard_guru.php?action=hapus_kuis&id=' . $row['id'] . '" onclick="return confirm(\'Yakin hapus kuis ini?\')" class="btn btn-danger table-action-btn"><i data-lucide="trash-2" class="w-3 h-3 mr-1"></i>Hapus</a>
                                          </td></tr>';
                                }
                                echo '</tbody></table></div>';
                            } else { echo '<p class="text-slate-600">Anda belum membuat kuis apapun.</p>'; }
                            $stmt_lihat_kuis->close();
                        } else { echo '<p class="text-red-500">Gagal memuat daftar kuis.</p>'; }
                        break;
                    case 'pengumuman':
                    case 'edit_pengumuman':
                        $is_ann_edit_mode = ($page === 'edit_pengumuman' && isset($announcement_edit));
                        ?>
                        <h1 class="text-2xl font-semibold text-slate-800 mb-6 flex items-center"><i data-lucide="megaphone" class="w-7 h-7 mr-2 text-indigo-600"></i><?php echo $is_ann_edit_mode ? 'Edit Pengumuman' : 'Buat Pengumuman Baru'; ?></h1>
                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?page=<?php echo $is_ann_edit_mode ? 'edit_pengumuman&id='.$announcement_edit['id'] : 'pengumuman'; ?>" class="space-y-6">
                            <?php if ($is_ann_edit_mode): ?>
                                <input type="hidden" name="announcement_id" value="<?php echo htmlspecialchars($announcement_edit['id']); ?>">
                            <?php endif; ?>
                            <div>
                                <label for="judul_pengumuman" class="block text-sm font-medium text-slate-700 mb-1">Judul Pengumuman <span class="text-red-500">*</span></label>
                                <input type="text" name="judul_pengumuman" id="judul_pengumuman" required class="form-input" placeholder="Contoh: Info Libur Sekolah" value="<?php echo $is_ann_edit_mode ? htmlspecialchars($announcement_edit['title']) : ''; ?>">
                            </div>
                            <div>
                                <label for="isi_pengumuman" class="block text-sm font-medium text-slate-700 mb-1">Isi Pengumuman <span class="text-red-500">*</span></label>
                                <textarea name="isi_pengumuman" id="isi_pengumuman" rows="8" required class="form-textarea" placeholder="Tulis isi pengumuman lengkap di sini..."><?php echo $is_ann_edit_mode ? htmlspecialchars($announcement_edit['content']) : ''; ?></textarea>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700 mb-1">Target Kelas</label>
                                <input type="text" readonly value="Kelas <?php echo htmlspecialchars($kelas_ajar); ?>" class="form-input bg-slate-100 cursor-not-allowed">
                            </div>
                            <div>
                                <button type="submit" name="<?php echo $is_ann_edit_mode ? 'update_pengumuman' : 'submit_pengumuman'; ?>" class="btn btn-primary">
                                    <i data-lucide="<?php echo $is_ann_edit_mode ? 'save' : 'send'; ?>" class="w-4 h-4 mr-2"></i>
                                    <?php echo $is_ann_edit_mode ? 'Simpan Perubahan' : 'Kirim Pengumuman'; ?>
                                </button>
                            </div>
                        </form>
                        <?php
                        break;
                    case 'lihat_pengumuman':
                        ?>
                        <div class="flex justify-between items-center mb-6">
                            <h1 class="text-2xl font-semibold text-slate-800 flex items-center"><i data-lucide="layout-list" class="w-7 h-7 mr-2 text-indigo-600"></i>Daftar Pengumuman Saya</h1>
                            <a href="dashboard_guru.php?page=pengumuman" class="btn btn-primary">
                                <i data-lucide="plus-circle" class="w-4 h-4 mr-2"></i>Buat Pengumuman Baru
                            </a>
                        </div>
                        <?php
                        $stmt_lihat_ann = $conn->prepare("SELECT id, title, LEFT(content, 100) as ringkasan_konten, DATE_FORMAT(created_at, '%d %M %Y %H:%i') as tgl_buat FROM announcements WHERE teacher_id = ? ORDER BY created_at DESC");
                        if ($stmt_lihat_ann) {
                            $stmt_lihat_ann->bind_param("i", $guru_id);
                            $stmt_lihat_ann->execute();
                            $result_lihat_ann = $stmt_lihat_ann->get_result();
                            if ($result_lihat_ann->num_rows > 0) {
                                echo '<div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200"><thead class="bg-gray-50"><tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Judul</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ringkasan</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tgl Dibuat</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                                      </tr></thead><tbody class="bg-white divide-y divide-gray-200">';
                                while ($row = $result_lihat_ann->fetch_assoc()) {
                                    echo '<tr><td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">' . htmlspecialchars($row['title']) . '</td>';
                                    echo '<td class="px-6 py-4 text-sm text-gray-500">' . htmlspecialchars($row['ringkasan_konten']) . (strlen($row['ringkasan_konten']) >= 100 ? '...' : '') . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">' . htmlspecialchars($row['tgl_buat']) . '</td>';
                                    echo '<td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-1">
                                            <a href="dashboard_guru.php?page=edit_pengumuman&id=' . $row['id'] . '" class="btn btn-warning table-action-btn"><i data-lucide="edit-3" class="w-3 h-3 mr-1"></i>Edit</a>
                                            <a href="dashboard_guru.php?action=hapus_pengumuman&id=' . $row['id'] . '" onclick="return confirm(\'Yakin hapus pengumuman ini?\')" class="btn btn-danger table-action-btn"><i data-lucide="trash-2" class="w-3 h-3 mr-1"></i>Hapus</a>
                                          </td></tr>';
                                }
                                echo '</tbody></table></div>';
                            } else { echo '<p class="text-slate-600">Anda belum membuat pengumuman apapun.</p>'; }
                            $stmt_lihat_ann->close();
                        } else { echo '<p class="text-red-500">Gagal memuat daftar pengumuman.</p>'; }
                        break;
                    case 'statistik_siswa':
                        echo '<h1 class="text-2xl font-semibold text-slate-800 mb-6 flex items-center"><i data-lucide="users" class="w-7 h-7 mr-2 text-indigo-600"></i>Statistik Siswa Kelas ' . htmlspecialchars($kelas_ajar) . '</h1>';
                        $stmt_siswa_kelas = $conn->prepare("SELECT id, nama, email, foto_profil_url, nama_panggilan FROM users WHERE role = 'siswa' AND kelas = ? ORDER BY nama ASC");
                        if($stmt_siswa_kelas){
                            $stmt_siswa_kelas->bind_param("s", $kelas_ajar);
                            $stmt_siswa_kelas->execute();
                            $result_siswa_kelas = $stmt_siswa_kelas->get_result();
                            $jumlah_siswa = $result_siswa_kelas->num_rows;

                            echo '<p class="mb-4 text-slate-700">Jumlah siswa di kelas Anda: <span class="font-semibold">'.$jumlah_siswa.'</span></p>';

                            if($jumlah_siswa > 0){
                                echo '<div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">';
                                while($siswa = $result_siswa_kelas->fetch_assoc()){
                                    $foto_profil_siswa = (!empty($siswa['foto_profil_url'])) ? htmlspecialchars($siswa['foto_profil_url']) : 'https://placehold.co/80x80/A7F3D0/14532D?text=' . strtoupper(substr($siswa['nama'], 0, 1));
                                    $nama_tampil_siswa = !empty($siswa['nama_panggilan']) ? $siswa['nama_panggilan'] : $siswa['nama'];
                                    echo '<a href="dashboard_guru.php?page=detail_statistik_siswa&siswa_id='.$siswa['id'].'" class="block p-4 border rounded-lg hover:shadow-lg transition-shadow bg-slate-50 hover:bg-indigo-50">';
                                    echo '<div class="flex items-center space-x-3">';
                                    echo '<img src="'.$foto_profil_siswa.'" alt="Foto '.htmlspecialchars($nama_tampil_siswa).'" class="w-12 h-12 rounded-full object-cover border-2 border-indigo-200">';
                                    echo '<div>';
                                    echo '<h3 class="font-semibold text-indigo-700">'.htmlspecialchars($nama_tampil_siswa).'</h3>';
                                    echo '<p class="text-xs text-slate-500">'.htmlspecialchars($siswa['email']).'</p>';
                                    echo '</div>';
                                    echo '</div>';
                                    echo '</a>';
                                }
                                echo '</div>';
                            } else {
                                echo '<p class="text-slate-500">Belum ada siswa di kelas ini.</p>';
                            }
                            $stmt_siswa_kelas->close();
                        } else {
                            echo '<p class="text-red-500">Gagal memuat data siswa.</p>';
                        }
                        break;
                    case 'detail_statistik_siswa':
                        if(isset($_GET['siswa_id'])){
                            $detail_siswa_id = intval($_GET['siswa_id']);
                            $stmt_detail_siswa = $conn->prepare("SELECT id, nama, email, kelas, foto_profil_url, nama_panggilan FROM users WHERE id = ? AND role = 'siswa' AND kelas = ?");
                            if($stmt_detail_siswa){
                                $stmt_detail_siswa->bind_param("is", $detail_siswa_id, $kelas_ajar);
                                $stmt_detail_siswa->execute();
                                $result_detail_siswa = $stmt_detail_siswa->get_result();
                                if($siswa_detail = $result_detail_siswa->fetch_assoc()){
                                    $foto_profil_detail = (!empty($siswa_detail['foto_profil_url'])) ? htmlspecialchars($siswa_detail['foto_profil_url']) : 'https://placehold.co/100x100/A7F3D0/14532D?text=' . strtoupper(substr($siswa_detail['nama'], 0, 1));
                                    $nama_tampil_detail = !empty($siswa_detail['nama_panggilan']) ? $siswa_detail['nama_panggilan'] : $siswa_detail['nama'];

                                    echo '<div class="flex justify-between items-center mb-6">';
                                    echo '<h1 class="text-2xl font-semibold text-slate-800 flex items-center"><img src="'.$foto_profil_detail.'" alt="Foto" class="w-10 h-10 rounded-full mr-3 object-cover">Detail Statistik: <span class="text-indigo-600 ml-2">'.htmlspecialchars($nama_tampil_detail).'</span></h1>';
                                    echo '<a href="dashboard_guru.php?page=statistik_siswa" class="btn btn-primary bg-slate-500 hover:bg-slate-600"><i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>Kembali</a>';
                                    echo '</div>';
                                    echo '<p class="text-sm text-slate-500 mb-6">Kelas: '.htmlspecialchars($siswa_detail['kelas']).' | Email: '.htmlspecialchars($siswa_detail['email']).'</p>';
                                    
                                    echo '<h2 class="text-xl font-semibold text-slate-700 mt-6 mb-3 flex items-center"><i data-lucide="award" class="w-5 h-5 mr-2 text-amber-500"></i>Nilai Kuis</h2>';
                                    // ... (kode nilai kuis tetap sama) ...
                                     $stmt_nilai_kuis = $conn->prepare("SELECT q.title as judul_kuis, qa.score, DATE_FORMAT(qa.completed_at, '%d %M %Y %H:%i') as tgl_selesai 
                                                                      FROM quiz_attempts qa 
                                                                      JOIN quizzes q ON qa.quiz_id = q.id
                                                                      WHERE qa.student_id = ? ORDER BY qa.completed_at DESC");
                                    $total_skor_kuis = 0;
                                    $jumlah_kuis_dikerjakan = 0;
                                    if($stmt_nilai_kuis){
                                        $stmt_nilai_kuis->bind_param("i", $detail_siswa_id);
                                        $stmt_nilai_kuis->execute();
                                        $result_nilai_kuis = $stmt_nilai_kuis->get_result();
                                        if($result_nilai_kuis->num_rows > 0){
                                            echo '<div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200"><thead class="bg-gray-50"><tr>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Judul Kuis</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Skor</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tanggal Selesai</th>
                                                  </tr></thead><tbody class="bg-white divide-y divide-gray-200">';
                                            while($nilai = $result_nilai_kuis->fetch_assoc()){
                                                echo '<tr>';
                                                echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">'.htmlspecialchars($nilai['judul_kuis']).'</td>';
                                                echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">'.htmlspecialchars(number_format($nilai['score'],2)).'</td>';
                                                echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">'.htmlspecialchars($nilai['tgl_selesai']).'</td>';
                                                echo '</tr>';
                                                $total_skor_kuis += $nilai['score'];
                                                $jumlah_kuis_dikerjakan++;
                                            }
                                            echo '</tbody></table></div>';
                                            if($jumlah_kuis_dikerjakan > 0){
                                                $rata_rata_skor = $total_skor_kuis / $jumlah_kuis_dikerjakan;
                                                echo '<p class="mt-4 font-semibold text-slate-700">Total Rata-rata Skor Kuis: <span class="text-indigo-600 text-lg">'.number_format($rata_rata_skor, 2).'</span></p>';
                                            }
                                        } else {
                                            echo '<p class="text-slate-500">Siswa ini belum mengerjakan kuis apapun.</p>';
                                        }
                                        $stmt_nilai_kuis->close();
                                    } else { echo '<p class="text-red-500">Gagal memuat nilai kuis siswa.</p>'; }


                                    echo '<h2 class="text-xl font-semibold text-slate-700 mt-8 mb-3 flex items-center"><i data-lucide="book-check" class="w-5 h-5 mr-2 text-green-500"></i>Progres Materi</h2>';
                                    // ... (kode progres materi tetap sama) ...
                                     $stmt_progres_materi = $conn->prepare("SELECT m.title as judul_materi, sp.status, DATE_FORMAT(sp.completed_at, '%d %M %Y %H:%i') as tgl_selesai_materi
                                                                        FROM student_progress sp
                                                                        JOIN materials m ON sp.material_id = m.id
                                                                        WHERE sp.student_id = ? ORDER BY m.category, m.created_at"); 
                                    if($stmt_progres_materi){
                                        $stmt_progres_materi->bind_param("i", $detail_siswa_id);
                                        $stmt_progres_materi->execute();
                                        $result_progres_materi = $stmt_progres_materi->get_result();
                                        if($result_progres_materi->num_rows > 0){
                                             echo '<div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200"><thead class="bg-gray-50"><tr>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Judul Materi</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tanggal Selesai</th>
                                                  </tr></thead><tbody class="bg-white divide-y divide-gray-200">';
                                            while($progres = $result_progres_materi->fetch_assoc()){
                                                echo '<tr>';
                                                echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">'.htmlspecialchars($progres['judul_materi']).'</td>';
                                                echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">'.ucfirst(str_replace('_', ' ', htmlspecialchars($progres['status']))).'</td>';
                                                echo '<td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">'.($progres['status'] == 'selesai' && $progres['tgl_selesai_materi'] ? htmlspecialchars($progres['tgl_selesai_materi']) : 'N/A').'</td>';
                                                echo '</tr>';
                                            }
                                            echo '</tbody></table></div>';
                                        } else {
                                            echo '<p class="text-slate-500">Siswa ini belum memiliki progres materi.</p>';
                                        }
                                        $stmt_progres_materi->close();
                                    } else { echo '<p class="text-red-500">Gagal memuat progres materi siswa.</p>'; }


                                } else {
                                    echo '<p class="text-red-500">Data siswa tidak ditemukan.</p>';
                                }
                                $stmt_detail_siswa->close();
                            } else {
                                 echo '<p class="text-red-500">Gagal memuat detail siswa.</p>';
                            }
                        } else {
                            echo '<p class="text-red-500">ID Siswa tidak diberikan.</p>';
                        }
                        break;
                     case 'riwayat_absensi':
                        // ... (kode riwayat absensi tetap sama) ...
                        $current_year = date('Y');
                        $current_month = date('m');
                        $selected_year = isset($_GET['tahun']) ? intval($_GET['tahun']) : $current_year;
                        $selected_month = isset($_GET['bulan']) ? intval($_GET['bulan']) : $current_month;

                        if ($selected_month < 1 || $selected_month > 12) $selected_month = $current_month;
                        if ($selected_year < 2020 || $selected_year > $current_year + 5) $selected_year = $current_year; 
                        $nama_bulan_indonesia = [
                            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
                            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                        ];
                        $days_in_month = cal_days_in_month(CAL_GREGORIAN, $selected_month, $selected_year);

                        $students_history = [];
                        $stmt_students_hist = $conn->prepare("SELECT id, nama, nama_panggilan FROM users WHERE role = 'siswa' AND kelas = ? ORDER BY nama ASC");
                        if ($stmt_students_hist) {
                            $stmt_students_hist->bind_param("s", $kelas_ajar);
                            $stmt_students_hist->execute();
                            $result_students_hist = $stmt_students_hist->get_result();
                            while ($row_student_hist = $result_students_hist->fetch_assoc()) {
                                $students_history[] = $row_student_hist;
                            }
                            $stmt_students_hist->close();
                        } else {
                            $error_message .= " Gagal mengambil data siswa untuk riwayat.";
                        }

                        $attendance_records_hist = [];
                        if (!empty($students_history)) {
                            $stmt_att_hist = $conn->prepare("SELECT student_id, attendance_date, status FROM absensi WHERE teacher_id = ? AND class_target = ? AND YEAR(attendance_date) = ? AND MONTH(attendance_date) = ?");
                            if ($stmt_att_hist) {
                                $stmt_att_hist->bind_param("isii", $guru_id, $kelas_ajar, $selected_year, $selected_month);
                                $stmt_att_hist->execute();
                                $result_att_hist = $stmt_att_hist->get_result();
                                while ($row_att_hist = $result_att_hist->fetch_assoc()) {
                                    $day_of_month = date('j', strtotime($row_att_hist['attendance_date'])); 
                                    $attendance_records_hist[$row_att_hist['student_id']][$day_of_month] = $row_att_hist['status'];
                                }
                                $stmt_att_hist->close();
                            } else {
                                $error_message .= " Gagal mengambil data absensi untuk riwayat: " . $conn->error;
                            }
                        }
                        ?>
                        <div class="print-header"> 
                            <h1>Riwayat Absensi Kelas <?php echo htmlspecialchars($kelas_ajar); ?></h1>
                            <p>Bulan: <?php echo htmlspecialchars($nama_bulan_indonesia[$selected_month]) . ' ' . htmlspecialchars($selected_year); ?></p>
                            <p>Guru: <?php echo htmlspecialchars($nama_guru); ?></p>
                        </div>

                        <div class="flex flex-col sm:flex-row justify-between items-center mb-6 no-print">
                            <h1 class="text-2xl font-semibold text-slate-800">Riwayat Absensi Kelas <?php echo htmlspecialchars($kelas_ajar); ?></h1>
                            <div class="flex items-center space-x-2 mt-4 sm:mt-0">
                                <button onclick="window.print()" class="btn btn-primary bg-blue-500 hover:bg-blue-600 text-sm py-2 px-3">
                                    <i data-lucide="printer" class="w-4 h-4 mr-2"></i>Cetak Laporan
                                </button>
                                <a href="#" class="btn btn-success text-sm py-2 px-3" id="downloadCsvBtnHistory">
                                    <i data-lucide="download" class="w-4 h-4 mr-2"></i>Download CSV
                                </a>
                            </div>
                        </div>

                        <form method="GET" action="dashboard_guru.php" class="mb-6 flex flex-col sm:flex-row sm:items-end sm:space-x-3 space-y-3 sm:space-y-0 no-print">
                            <input type="hidden" name="page" value="riwayat_absensi">
                            <div>
                                <label for="bulan_history" class="block text-sm font-medium text-slate-700 mb-1">Bulan:</label>
                                <select name="bulan" id="bulan_history" class="form-select">
                                    <?php foreach ($nama_bulan_indonesia as $num => $nama): ?>
                                        <option value="<?php echo $num; ?>" <?php echo ($num == $selected_month) ? 'selected' : ''; ?>><?php echo htmlspecialchars($nama); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="tahun_history" class="block text-sm font-medium text-slate-700 mb-1">Tahun:</label>
                                <input type="number" name="tahun" id="tahun_history" value="<?php echo htmlspecialchars($selected_year); ?>" class="form-input" min="2020" max="<?php echo date('Y') + 5; ?>">
                            </div>
                            <button type="submit" class="btn btn-primary text-sm py-2 px-4 self-start sm:self-end">Tampilkan</button>
                        </form>

                        <p class="mb-4 text-slate-700 text-lg font-medium">Laporan Bulan: <span class="text-indigo-600"><?php echo htmlspecialchars($nama_bulan_indonesia[$selected_month]) . ' ' . htmlspecialchars($selected_year); ?></span></p>

                        <?php if (!empty($students_history)): ?>
                            <div class="overflow-x-auto shadow-md rounded-lg">
                                <table class="min-w-full divide-y divide-slate-300 border border-slate-300" id="attendanceHistoryTable">
                                    <thead class="bg-slate-100">
                                        <tr>
                                            <th class="px-2 py-2 text-left text-xs font-semibold text-slate-600 uppercase tracking-wider sticky left-0 bg-slate-100 z-10 border-r">No.</th>
                                            <th class="px-3 py-2 text-left text-xs font-semibold text-slate-600 uppercase tracking-wider sticky left-8 bg-slate-100 z-10 border-r min-w-[150px]">Nama Murid</th>
                                            <?php for ($day = 1; $day <= $days_in_month; $day++): ?>
                                                <th class="px-1.5 py-2 text-center text-xs font-semibold text-slate-600 uppercase tracking-wider min-w-[30px]"><?php echo $day; ?></th>
                                            <?php endfor; ?>
                                            <th class="px-2 py-2 text-center text-xs font-semibold text-slate-600 uppercase tracking-wider bg-green-100 min-w-[40px]">H</th>
                                            <th class="px-2 py-2 text-center text-xs font-semibold text-slate-600 uppercase tracking-wider bg-blue-100 min-w-[40px]">I</th>
                                            <th class="px-2 py-2 text-center text-xs font-semibold text-slate-600 uppercase tracking-wider bg-red-100 min-w-[40px]">A</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-slate-200">
                                        <?php foreach ($students_history as $index_hist => $student_hist):
                                            $student_id_hist = $student_hist['id'];
                                            $nama_siswa_display_hist = !empty($student_hist['nama_panggilan']) ? $student_hist['nama_panggilan'] : $student_hist['nama'];
                                            $total_h = 0; $total_i = 0; $total_a = 0;
                                        ?>
                                        <tr class="<?php echo $index_hist % 2 === 0 ? '' : 'bg-slate-50'; ?>">
                                            <td class="px-2 py-2 whitespace-nowrap text-sm text-slate-600 sticky left-0 <?php echo $index_hist % 2 === 0 ? 'bg-white' : 'bg-slate-50'; ?> z-10 border-r"><?php echo $index_hist + 1; ?>.</td>
                                            <td class="px-3 py-2 whitespace-nowrap text-sm font-medium text-slate-800 sticky left-8 <?php echo $index_hist % 2 === 0 ? 'bg-white' : 'bg-slate-50'; ?> z-10 border-r min-w-[150px]"><?php echo htmlspecialchars($nama_siswa_display_hist); ?></td>
                                            <?php for ($day = 1; $day <= $days_in_month; $day++):
                                                $status_hist = isset($attendance_records_hist[$student_id_hist][$day]) ? $attendance_records_hist[$student_id_hist][$day] : '-';
                                                $cell_class_hist = 'text-slate-500';
                                                if ($status_hist === 'H') { $cell_class_hist = 'text-green-600 font-semibold'; $total_h++; }
                                                elseif ($status_hist === 'I') { $cell_class_hist = 'text-blue-600 font-semibold'; $total_i++; }
                                                elseif ($status_hist === 'A') { $cell_class_hist = 'text-red-600 font-semibold'; $total_a++; }
                                            ?>
                                                <td class="px-1.5 py-2 whitespace-nowrap text-center text-sm <?php echo $cell_class_hist; ?>"><?php echo $status_hist; ?></td>
                                            <?php endfor; ?>
                                            <td class="px-2 py-2 whitespace-nowrap text-center text-sm font-bold text-green-700 bg-green-50"><?php echo $total_h; ?></td>
                                            <td class="px-2 py-2 whitespace-nowrap text-center text-sm font-bold text-blue-700 bg-blue-50"><?php echo $total_i; ?></td>
                                            <td class="px-2 py-2 whitespace-nowrap text-center text-sm font-bold text-red-700 bg-red-50"><?php echo $total_a; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php elseif (!empty($error_message) && strpos($error_message, "Gagal mengambil data siswa") !== false): ?>
                            <p class="text-red-600 text-center py-8">Gagal memuat data siswa. Silakan coba lagi nanti.</p>
                        <?php else: ?>
                            <p class="text-slate-600 text-center py-8">Tidak ada siswa yang terdaftar di kelas <?php echo htmlspecialchars($kelas_ajar); ?>.</p>
                        <?php endif; ?>
                        <?php if (empty($attendance_records_hist) && !empty($students_history)): ?>
                             <p class="text-slate-500 text-center mt-4 py-4">Belum ada data absensi untuk bulan <?php echo htmlspecialchars($nama_bulan_indonesia[$selected_month]) . ' ' . htmlspecialchars($selected_year); ?>.</p>
                        <?php endif; ?>
                        <?php
                        break;
                    case 'beranda':
                    default:
                        // ... (kode beranda tetap sama) ...
                        if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['simpan_absensi'])) {
                            $tanggal_absensi_input = $_POST['tanggal_absensi']; 
                            if (empty($tanggal_absensi_input)) {
                                $_SESSION['flash_error'] = "Tanggal absensi wajib diisi.";
                            } else {
                                $absensi_data = isset($_POST['absensi']) ? $_POST['absensi'] : [];
                                $catatan_data = isset($_POST['catatan']) ? $_POST['catatan'] : [];

                                if (empty($absensi_data)) {
                                     $_SESSION['flash_error'] = "Tidak ada data absensi yang dipilih untuk disimpan.";
                                } else {
                                    $conn->begin_transaction();
                                    try {
                                        $stmt_absensi = $conn->prepare("INSERT INTO absensi (student_id, teacher_id, class_target, attendance_date, status, notes) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), notes = VALUES(notes), updated_at = NOW()");
                                        if (!$stmt_absensi) throw new Exception("Gagal menyiapkan statement simpan absensi: " . $conn->error);

                                        foreach ($absensi_data as $student_id_str => $status) {
                                            $student_id = intval($student_id_str);
                                            $catatan_siswa = isset($catatan_data[$student_id]) ? trim($catatan_data[$student_id]) : null;

                                            if (!in_array($status, ['H', 'I', 'A'])) {
                                                continue;
                                            }
                                            
                                            $stmt_absensi->bind_param("iissss", $student_id, $guru_id, $kelas_ajar, $tanggal_absensi_input, $status, $catatan_siswa);
                                            if (!$stmt_absensi->execute()) {
                                                throw new Exception("Gagal menyimpan absensi untuk siswa ID " . $student_id . ": " . $stmt_absensi->error);
                                            }
                                        }
                                        $stmt_absensi->close();
                                        $conn->commit();
                                        $_SESSION['flash_success'] = "Absensi untuk tanggal " . htmlspecialchars(date('d M Y', strtotime($tanggal_absensi_input))) . " berhasil disimpan.";
                                    } catch (Exception $e) {
                                        $conn->rollback();
                                        $_SESSION['flash_error'] = "Gagal menyimpan absensi: " . $e->getMessage();
                                        error_log("Error simpan absensi (Guru ID: $guru_id, Kelas: $kelas_ajar): " . $e->getMessage());
                                    }
                                }
                            }
                            header("Location: dashboard_guru.php?page=beranda&tanggal=" . urlencode($tanggal_absensi_input));
                            exit();
                        }

                        $students_for_attendance = [];
                        $stmt_students_att = $conn->prepare("SELECT id, nama, nama_panggilan FROM users WHERE role = 'siswa' AND kelas = ? ORDER BY nama ASC");
                        if ($stmt_students_att) {
                            $stmt_students_att->bind_param("s", $kelas_ajar);
                            $stmt_students_att->execute();
                            $result_students_att = $stmt_students_att->get_result();
                            while ($row_student_att = $result_students_att->fetch_assoc()) {
                                $students_for_attendance[] = $row_student_att;
                            }
                            $stmt_students_att->close();
                        } else {
                            $error_message = "Gagal mengambil data siswa: " . $conn->error;
                        }

                        $selected_date_att = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d'); 
                        $existing_attendance_data = [];
                        if (!empty($students_for_attendance)) { 
                            $stmt_existing_att_data = $conn->prepare("SELECT student_id, status, notes FROM absensi WHERE teacher_id = ? AND class_target = ? AND attendance_date = ?");
                            if ($stmt_existing_att_data) {
                                $stmt_existing_att_data->bind_param("iss", $guru_id, $kelas_ajar, $selected_date_att);
                                $stmt_existing_att_data->execute();
                                $result_existing_att_data = $stmt_existing_att_data->get_result();
                                while ($row_att_data = $result_existing_att_data->fetch_assoc()) {
                                    $existing_attendance_data[$row_att_data['student_id']] = ['status' => $row_att_data['status'], 'notes' => $row_att_data['notes']];
                                }
                                $stmt_existing_att_data->close();
                            } else {
                                $error_message .= ($error_message ? " " : "") . "Gagal mengambil data absensi yang sudah ada: " . $conn->error;
                            }
                        }
                        ?>
                        <div class="flex justify-between items-center mb-4">
                            <div>
                                <h1 class="text-2xl font-semibold text-slate-800">Absensi Kelas <?php echo htmlspecialchars($kelas_ajar); ?></h1>
                                <p class="text-sm text-slate-600">Guru: <?php echo htmlspecialchars($nama_guru); ?></p>
                            </div>
                            <i data-lucide="calendar-check-2" class="w-10 h-10 text-indigo-500"></i>
                        </div>

                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?page=beranda" class="bg-white p-0 md:p-0 rounded-lg">
                            <div class="mb-5 p-4 border-b border-slate-200 bg-slate-50 rounded-t-lg">
                                <label for="tanggal_absensi" class="block text-sm font-medium text-slate-700 mb-1">Pilih Tanggal Absensi:</label>
                                <div class="flex items-center">
                                    <input type="date" name="tanggal_absensi" id="tanggal_absensi" value="<?php echo htmlspecialchars($selected_date_att); ?>" required class="form-input w-full md:w-auto" onchange="if(this.value) { window.location.href='dashboard_guru.php?page=beranda&tanggal='+this.value }">
                                    <noscript>
                                        <button type="submit" class="btn btn-primary ml-2 text-sm py-1.5 px-3">Lihat Tanggal</button>
                                    </noscript>
                                </div>
                            </div>

                            <?php if (!empty($students_for_attendance)): ?>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-slate-200">
                                        <thead class="bg-slate-100">
                                            <tr>
                                                <th class="px-3 py-3 text-left text-xs font-semibold text-slate-600 uppercase tracking-wider">No.</th>
                                                <th class="px-3 py-3 text-left text-xs font-semibold text-slate-600 uppercase tracking-wider">Nama Murid</th>
                                                <th class="px-3 py-3 text-center text-xs font-semibold text-slate-600 uppercase tracking-wider">Kehadiran</th>
                                                <th class="px-3 py-3 text-left text-xs font-semibold text-slate-600 uppercase tracking-wider w-2/5 sm:w-1/3">Catatan</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white divide-y divide-slate-200">
                                            <?php foreach ($students_for_attendance as $index_att => $student_att):
                                                $student_id_att = $student_att['id'];
                                                $current_status_att = isset($existing_attendance_data[$student_id_att]['status']) ? $existing_attendance_data[$student_id_att]['status'] : '';
                                                $current_notes_att = isset($existing_attendance_data[$student_id_att]['notes']) ? $existing_attendance_data[$student_id_att]['notes'] : '';
                                                $nama_siswa_display_att = !empty($student_att['nama_panggilan']) ? $student_att['nama_panggilan'] : $student_att['nama'];
                                            ?>
                                            <tr class="<?php echo $index_att % 2 === 0 ? '' : 'bg-slate-50'; ?>">
                                                <td class="px-3 py-3 whitespace-nowrap text-sm text-slate-600"><?php echo $index_att + 1; ?>.</td>
                                                <td class="px-3 py-3 whitespace-nowrap text-sm font-medium text-slate-800"><?php echo htmlspecialchars($nama_siswa_display_att); ?></td>
                                                <td class="px-1 py-3 whitespace-nowrap text-sm text-slate-700">
                                                    <div class="flex items-center justify-center space-x-1 sm:space-x-3">
                                                        <label class="flex items-center cursor-pointer p-1.5 rounded-md hover:bg-green-50">
                                                            <input type="radio" name="absensi[<?php echo $student_id_att; ?>]" value="H" class="form-radio text-green-600 focus:ring-green-500" <?php echo $current_status_att === 'H' ? 'checked' : ''; ?> required>
                                                            <span class="ml-1.5 text-xs sm:text-sm text-green-700 font-medium">Hadir</span>
                                                        </label>
                                                        <label class="flex items-center cursor-pointer p-1.5 rounded-md hover:bg-blue-50">
                                                            <input type="radio" name="absensi[<?php echo $student_id_att; ?>]" value="I" class="form-radio text-blue-600 focus:ring-blue-500" <?php echo $current_status_att === 'I' ? 'checked' : ''; ?>>
                                                            <span class="ml-1.5 text-xs sm:text-sm text-blue-700 font-medium">Izin</span>
                                                        </label>
                                                        <label class="flex items-center cursor-pointer p-1.5 rounded-md hover:bg-red-50">
                                                            <input type="radio" name="absensi[<?php echo $student_id_att; ?>]" value="A" class="form-radio text-red-600 focus:ring-red-500" <?php echo $current_status_att === 'A' ? 'checked' : ''; ?>>
                                                            <span class="ml-1.5 text-xs sm:text-sm text-red-700 font-medium">Alpa</span>
                                                        </label>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-3 whitespace-nowrap">
                                                    <input type="text" name="catatan[<?php echo $student_id_att; ?>]" value="<?php echo htmlspecialchars($current_notes_att); ?>" class="form-input text-sm py-1.5 w-full" placeholder="Catatan singkat...">
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="mt-6 p-4 border-t border-slate-200">
                                    <button type="submit" name="simpan_absensi" class="btn btn-primary w-full sm:w-auto">
                                        <i data-lucide="save" class="w-4 h-4 mr-2"></i>Simpan Absensi Tanggal <?php echo htmlspecialchars(date('d M Y', strtotime($selected_date_att))); ?>
                                    </button>
                                </div>
                            <?php elseif (!empty($error_message) && strpos($error_message, "Gagal mengambil data siswa") !== false) : ?>
                                 <p class="text-red-600 text-center py-8">Gagal memuat data siswa. Silakan coba lagi nanti.</p>
                            <?php else: ?>
                                <p class="text-slate-600 text-center py-8">Tidak ada siswa yang terdaftar di kelas <?php echo htmlspecialchars($kelas_ajar); ?> untuk diabsen.</p>
                            <?php endif; ?>
                        </form>
                         <div class="mt-6 p-4 border border-slate-200 rounded-md bg-slate-50 text-sm">
                            <h3 class="text-md font-semibold mb-2 text-slate-700">Keterangan Status:</h3>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <p><span class="font-bold text-green-600">H</span>: Hadir</p>
                                <p><span class="font-bold text-blue-600">I</span>: Izin</p>
                                <p><span class="font-bold text-red-600">A</span>: Alpa (Tanpa Keterangan)</p>
                            </div>
                        </div>
                        <?php
                        break;
                }
                ?>
            </div>
        </main>
    </div>

    <!-- Barcode Generation Modal -->
    <div id="barcodeModal" class="modal">
        <div class="modal-content">
            <i data-lucide="check-circle" class="icon"></i>
            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-2">Sukses!</h3>
            <p class="text-sm text-gray-600" id="barcodeModalMessage">Pratinjau barcode berhasil dibuat.</p>
            <div class="mt-4">
                <button id="closeBarcodeModal" class="btn btn-primary w-full">OK</button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            } else {
                console.error('Lucide library not loaded.');
            }

            const dateInput = document.getElementById('tanggal_absensi');
            if (dateInput) {
                dateInput.addEventListener('change', function() {
                    if (this.value) {
                         window.location.href = 'dashboard_guru.php?page=beranda&tanggal=' + this.value;
                    }
                });
            }
            
            // Barcode Modal
            const barcodeModal = document.getElementById('barcodeModal');
            const closeBarcodeModalBtn = document.getElementById('closeBarcodeModal');
            const barcodeModalMessageEl = document.getElementById('barcodeModalMessage');

            function showBarcodeModal(message) {
                if(barcodeModalMessageEl) barcodeModalMessageEl.textContent = message;
                if(barcodeModal) barcodeModal.style.display = 'flex';
                 if (typeof lucide !== 'undefined') { // Re-initialize icons if modal was hidden
                    lucide.createIcons();
                }
            }

            if(closeBarcodeModalBtn) {
                closeBarcodeModalBtn.onclick = function() {
                    if(barcodeModal) barcodeModal.style.display = 'none';
                }
            }
            window.onclick = function(event) {
                if (event.target == barcodeModal) {
                    if(barcodeModal) barcodeModal.style.display = "none";
                }
            }

            // Generate Barcode for Materi (Buat Materi)
            const generateBarcodeMateriBtn = document.getElementById('generate_barcode_materi_btn');
            if (generateBarcodeMateriBtn) {
                generateBarcodeMateriBtn.addEventListener('click', function() {
                    const link = document.getElementById('link_for_barcode_materi').value;
                    const previewImg = document.getElementById('barcode_preview_materi_img');
                    const hiddenDataUrlInput = document.getElementById('hidden_barcode_data_url_materi');
                    if (link && previewImg && hiddenDataUrlInput) {
                        if (typeof QRious !== 'undefined') {
                            try {
                                var qr = new QRious({
                                  value: link,
                                  size: 128,
                                  padding: 8 // Tambahkan padding agar lebih mudah discan
                                });
                                previewImg.src = qr.toDataURL('image/png');
                                hiddenDataUrlInput.value = qr.toDataURL('image/png');
                                showBarcodeModal('Pratinjau barcode untuk materi berhasil dibuat. Barcode ini akan disimpan saat Anda menyimpan materi.');
                            } catch (e) {
                                console.error("Error generating QR code for materi: ", e);
                                previewImg.src = 'https://placehold.co/128x128/fecaca/991b1b?text=Error+QR'; // Error placeholder
                                hiddenDataUrlInput.value = '';
                                showBarcodeModal('Gagal membuat pratinjau barcode. Pastikan link valid.');
                            }
                        } else {
                             showBarcodeModal('QRious library not loaded.');
                        }
                    } else {
                        showBarcodeModal('Silakan masukkan link terlebih dahulu.');
                    }
                });
            }
            
            // Generate Barcode for Materi (Edit Materi)
            const generateBarcodeMateriBtnEdit = document.getElementById('generate_barcode_materi_btn_edit');
            if (generateBarcodeMateriBtnEdit) {
                generateBarcodeMateriBtnEdit.addEventListener('click', function() {
                    const link = document.getElementById('link_for_barcode_materi_edit').value;
                    const previewImg = document.getElementById('barcode_preview_materi_img_edit');
                    const hiddenDataUrlInput = document.getElementById('hidden_barcode_data_url_materi'); // ID sama dengan form buat
                    if (link && previewImg && hiddenDataUrlInput) {
                         if (typeof QRious !== 'undefined') {
                            try {
                                var qr = new QRious({ value: link, size: 128, padding: 8 });
                                previewImg.src = qr.toDataURL('image/png');
                                hiddenDataUrlInput.value = qr.toDataURL('image/png');
                                showBarcodeModal('Pratinjau barcode baru untuk materi berhasil dibuat. Perubahan barcode akan disimpan saat Anda menyimpan materi.');
                            } catch (e) {
                                console.error("Error generating QR code for edit materi: ", e);
                                previewImg.src = 'https://placehold.co/128x128/fecaca/991b1b?text=Error+QR';
                                hiddenDataUrlInput.value = '';
                                showBarcodeModal('Gagal membuat pratinjau barcode. Pastikan link valid.');
                            }
                        } else { showBarcodeModal('QRious library not loaded.'); }
                    } else {
                        showBarcodeModal('Silakan masukkan link untuk generate barcode baru.');
                    }
                });
            }

            // Generate Barcode for Tugas (Buat & Edit Tugas)
            const generateBarcodeTugasBtn = document.getElementById('generate_barcode_tugas_btn');
            if (generateBarcodeTugasBtn) {
                generateBarcodeTugasBtn.addEventListener('click', function() {
                    const link = document.getElementById('link_for_barcode_tugas').value;
                    const previewImg = document.getElementById('barcode_preview_tugas_img');
                    const hiddenDataUrlInput = document.getElementById('hidden_barcode_data_url_tugas');
                     if (link && previewImg && hiddenDataUrlInput) {
                        if (typeof QRious !== 'undefined') {
                            try {
                                var qr = new QRious({ value: link, size: 128, padding: 8 });
                                previewImg.src = qr.toDataURL('image/png');
                                hiddenDataUrlInput.value = qr.toDataURL('image/png');
                                showBarcodeModal('Pratinjau barcode untuk tugas berhasil dibuat. Barcode ini akan disimpan saat Anda menyimpan tugas.');
                            } catch (e) {
                                console.error("Error generating QR code for tugas: ", e);
                                previewImg.src = 'https://placehold.co/128x128/fecaca/991b1b?text=Error+QR';
                                hiddenDataUrlInput.value = '';
                                showBarcodeModal('Gagal membuat pratinjau barcode. Pastikan link valid.');
                            }
                        } else { showBarcodeModal('QRious library not loaded.'); }
                    } else {
                        showBarcodeModal('Silakan masukkan link terlebih dahulu.');
                    }
                });
            }
            
            // Download CSV for Riwayat Absensi
            const downloadCsvBtnHist = document.getElementById('downloadCsvBtnHistory');
            if(downloadCsvBtnHist){
                downloadCsvBtnHist.addEventListener('click', function(e) {
                    e.preventDefault(); 
                    let csvContent = "data:text/csv;charset=utf-8,";
                    const table = document.getElementById("attendanceHistoryTable");
                    if (!table) {
                        alert("Tabel riwayat absensi tidak ditemukan.");
                        return;
                    }
                    const rows = table.querySelectorAll("tr");
                    
                    const headerCells = rows[0].querySelectorAll("th");
                    let headerRowArray = [];
                    headerCells.forEach(cell => headerRowArray.push('"' + cell.innerText.trim().replace(/"/g, '""') + '"')); // Quote and escape quotes
                    csvContent += headerRowArray.join(",") + "\r\n";

                    for (let i = 1; i < rows.length; i++) {
                        const cells = rows[i].querySelectorAll("td");
                        let dataRowArray = [];
                        cells.forEach(cell => dataRowArray.push('"' + cell.innerText.trim().replace(/"/g, '""') + '"'));
                        csvContent += dataRowArray.join(",") + "\r\n";
                    }
                    
                    const encodedUri = encodeURI(csvContent);
                    const link = document.createElement("a");
                    link.setAttribute("href", encodedUri);
                    const fileName = `Riwayat_Absensi_<?php echo htmlspecialchars($kelas_ajar ?? 'Kelas'); ?>_<?php echo htmlspecialchars($nama_bulan_indonesia[$selected_month] ?? 'Bulan'); ?>_<?php echo htmlspecialchars($selected_year ?? 'Tahun'); ?>.csv`;
                    link.setAttribute("download", fileName);
                    document.body.appendChild(link); 
                    link.click();
                    document.body.removeChild(link);
                });
            }

        });
    </script>
</body>
</html>