<?php
// File ini akan di-include di dashboard_guru.php
// Variabel $materi_edit akan tersedia jika dalam mode edit (berisi data materi dari database)
// Variabel $kelas_ajar tersedia dari session guru
// Variabel $conn untuk koneksi database juga tersedia

$is_edit_mode = isset($materi_edit) && $materi_edit !== null;
$form_action_url = htmlspecialchars($_SERVER["PHP_SELF"]) . "?page=" . ($is_edit_mode ? "edit_materi&id=" . $materi_edit['id'] : "buat_materi");

?>
<h1 class="text-2xl font-semibold text-slate-800 mb-6">
    <?php echo $is_edit_mode ? 'Edit Materi' : 'Buat Materi Baru'; ?>
</h1>

<form method="POST" action="<?php echo $form_action_url; ?>" enctype="multipart/form-data" class="space-y-6">
    <?php if ($is_edit_mode): ?>
        <input type="hidden" name="material_id" value="<?php echo htmlspecialchars($materi_edit['id']); ?>">
    <?php endif; ?>

    <div>
        <label for="judul_materi" class="block text-sm font-medium text-slate-700 mb-1">Judul Materi <span class="text-red-500">*</span></label>
        <input type="text" name="judul_materi" id="judul_materi" required class="form-input w-full" placeholder="Contoh: Pengenalan Angka 1-10" value="<?php echo $is_edit_mode ? htmlspecialchars($materi_edit['title']) : ''; ?>">
    </div>

    <div>
        <label for="deskripsi_materi" class="block text-sm font-medium text-slate-700 mb-1">Deskripsi / Konten Materi</label>
        <textarea name="deskripsi_materi" id="deskripsi_materi" rows="6" class="form-textarea w-full" placeholder="Jelaskan isi materi, bisa berupa teks, atau instruksi untuk file yang diunggah..."><?php echo $is_edit_mode ? htmlspecialchars($materi_edit['description']) : ''; ?></textarea>
    </div>

    <div>
        <label for="kategori_materi" class="block text-sm font-medium text-slate-700 mb-1">Pelajaran (Kategori) <span class="text-red-500">*</span></label>
        <select name="kategori_materi" id="kategori_materi" required class="form-select w-full">
            <option value="">Pilih Pelajaran</option>
            <option value="Matematika" <?php echo ($is_edit_mode && $materi_edit['category'] == 'Matematika') ? 'selected' : ''; ?>>Matematika</option>
            <option value="IPA" <?php echo ($is_edit_mode && $materi_edit['category'] == 'IPA') ? 'selected' : ''; ?>>IPA</option>
            <option value="Bahasa Indonesia" <?php echo ($is_edit_mode && $materi_edit['category'] == 'Bahasa Indonesia') ? 'selected' : ''; ?>>Bahasa Indonesia</option>
            <option value="Lainnya" <?php echo ($is_edit_mode && $materi_edit['category'] == 'Lainnya') ? 'selected' : ''; ?>>Lainnya</option>
        </select>
    </div>
    
    <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Kelas Target</label>
        <input type="text" readonly value="Kelas <?php echo htmlspecialchars($kelas_ajar); ?>" class="form-input w-full bg-slate-100 cursor-not-allowed">
        <!-- class_target akan diambil dari session guru saat penyimpanan -->
    </div>

    <div>
        <label for="material_files" class="block text-sm font-medium text-slate-700 mb-1">Unggah File Materi (Gambar, Video, PDF, dll. - bisa lebih dari satu)</label>
        <input type="file" name="material_files[]" id="material_files" multiple class="block w-full text-sm text-slate-500
            file:mr-4 file:py-2 file:px-4
            file:rounded-full file:border-0
            file:text-sm file:font-semibold
            file:bg-indigo-50 file:text-indigo-700
            hover:file:bg-indigo-100">
        <p class="mt-1 text-xs text-slate-500">Anda bisa memilih beberapa file sekaligus. File yang ada akan diganti jika Anda mengunggah file baru saat mode edit.</p>
        <?php
        if ($is_edit_mode) {
            // Tampilkan file yang sudah ada
            $stmt_files_edit = $conn->prepare("SELECT id, file_name, file_path FROM material_files WHERE material_id = ?");
            if ($stmt_files_edit) {
                $stmt_files_edit->bind_param("i", $materi_edit['id']);
                $stmt_files_edit->execute();
                $result_files_edit = $stmt_files_edit->get_result();
                if ($result_files_edit->num_rows > 0) {
                    echo '<p class="mt-2 text-sm font-medium text-slate-700">File saat ini:</p><ul class="list-disc list-inside text-sm text-slate-600">';
                    while($file_row = $result_files_edit->fetch_assoc()){
                        echo '<li>' . htmlspecialchars($file_row['file_name']) . 
                             ' (<a href="' . htmlspecialchars($file_row['file_path']) . '" target="_blank" class="text-indigo-600 hover:underline">Lihat</a>)' .
                             // Opsi hapus file individual bisa ditambahkan di sini dengan AJAX atau submit form terpisah
                             '</li>';
                    }
                    echo '</ul>';
                } else {
                    echo '<p class="mt-2 text-sm text-slate-500">Belum ada file materi terunggah.</p>';
                }
                $stmt_files_edit->close();
            }
        }
        ?>
    </div>

    <div>
        <label for="barcode_image" class="block text-sm font-medium text-slate-700 mb-1">Unggah Gambar Barcode/Kode Unik (Opsional)</label>
        <input type="file" name="barcode_image" id="barcode_image" accept="image/*" class="block w-full text-sm text-slate-500
            file:mr-4 file:py-2 file:px-4
            file:rounded-full file:border-0
            file:text-sm file:font-semibold
            file:bg-pink-50 file:text-pink-700
            hover:file:bg-pink-100">
        <?php
        if ($is_edit_mode && !empty($materi_edit['barcode_image_path']) && file_exists($materi_edit['barcode_image_path'])) {
            echo '<div class="mt-2"><p class="text-sm font-medium text-slate-700">Barcode saat ini:</p><img src="'.htmlspecialchars($materi_edit['barcode_image_path']).'" alt="Barcode saat ini" class="h-20 w-auto border rounded mt-1"></div>';
            echo '<p class="mt-1 text-xs text-slate-500">Mengunggah barcode baru akan menggantikan yang lama.</p>';
        }
        ?>
    </div>

    <div>
        <button type="submit" name="<?php echo $is_edit_mode ? 'update_materi' : 'submit_materi'; ?>" class="btn btn-primary">
            <i data-lucide="<?php echo $is_edit_mode ? 'save' : 'plus-circle'; ?>" class="w-4 h-4 mr-2"></i>
            <?php echo $is_edit_mode ? 'Simpan Perubahan' : 'Simpan Materi'; ?>
        </button>
        <?php if ($is_edit_mode): ?>
            <a href="dashboard_guru.php?page=lihat_materi" class="ml-3 text-sm text-slate-600 hover:text-slate-800">Batal</a>
        <?php endif; ?>
    </div>
</form>
