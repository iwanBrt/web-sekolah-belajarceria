<?php
session_start();
require_once 'conect_db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'siswa') {
    header("Location: auth.php");
    exit();
}

$siswa_id = $_SESSION['user_id'];
$quiz_id = isset($_GET['quiz_id']) ? intval($_GET['quiz_id']) : 0;
$review_mode = isset($_GET['review']) && $_GET['review'] == 1;

$error_message = '';
$success_message = '';
$quiz_data = null;
$questions = [];
$attempt_data = null;
$student_answers = [];

if ($quiz_id <= 0) {
    $_SESSION['flash_error'] = "ID Kuis tidak valid.";
    header("Location: dashboard_siswa.php?page=kuis");
    exit();
}

// Ambil data kuis
$stmt_quiz = $conn->prepare("SELECT q.*, u.nama as nama_guru FROM quizzes q JOIN users u ON q.teacher_id = u.id WHERE q.id = ? AND q.status = 'aktif' AND q.class_target = ?");
if ($stmt_quiz) {
    $stmt_quiz->bind_param("is", $quiz_id, $_SESSION['user_kelas']);
    $stmt_quiz->execute();
    $result_quiz = $stmt_quiz->get_result();
    if ($result_quiz->num_rows === 1) {
        $quiz_data = $result_quiz->fetch_assoc();
    } else {
        $_SESSION['flash_error'] = "Kuis tidak ditemukan, tidak aktif, atau bukan untuk kelas Anda.";
        header("Location: dashboard_siswa.php?page=kuis");
        exit();
    }
    $stmt_quiz->close();
} else {
    die("Gagal menyiapkan data kuis.");
}

// Cek apakah siswa sudah pernah mengerjakan kuis ini
$stmt_check_attempt = $conn->prepare("SELECT * FROM quiz_attempts WHERE student_id = ? AND quiz_id = ?");
if($stmt_check_attempt){
    $stmt_check_attempt->bind_param("ii", $siswa_id, $quiz_id);
    $stmt_check_attempt->execute();
    $result_attempt = $stmt_check_attempt->get_result();
    if($result_attempt->num_rows > 0){
        $attempt_data = $result_attempt->fetch_assoc();
        if(!$review_mode){ // Jika bukan mode review dan sudah ada attempt, redirect
            $_SESSION['flash_info'] = "Anda sudah pernah mengerjakan kuis ini. Lihat hasil Anda.";
            header("Location: dashboard_siswa.php?page=kuis&review_quiz_id=".$quiz_id); // Atau ke halaman review khusus
            exit();
        }
        // Jika mode review, ambil jawaban siswa sebelumnya
        $stmt_prev_ans = $conn->prepare("SELECT question_id, selected_option_id, is_correct FROM quiz_answers WHERE attempt_id = ?");
        if($stmt_prev_ans){
            $stmt_prev_ans->bind_param("i", $attempt_data['id']);
            $stmt_prev_ans->execute();
            $res_prev_ans = $stmt_prev_ans->get_result();
            while($prev_ans_row = $res_prev_ans->fetch_assoc()){
                $student_answers[$prev_ans_row['question_id']] = ['selected_option_id' => $prev_ans_row['selected_option_id'], 'is_correct' => $prev_ans_row['is_correct']];
            }
            $stmt_prev_ans->close();
        }
    }
    $stmt_check_attempt->close();
}


// Ambil pertanyaan dan opsi
$stmt_questions = $conn->prepare("SELECT qq.id as q_id, qq.question_text, qo.id as opt_id, qo.option_text, qo.is_correct 
                                  FROM quiz_questions qq 
                                  JOIN quiz_options qo ON qq.id = qo.question_id 
                                  WHERE qq.quiz_id = ? ORDER BY qq.id ASC, qo.id ASC");
if ($stmt_questions) {
    $stmt_questions->bind_param("i", $quiz_id);
    $stmt_questions->execute();
    $result_questions = $stmt_questions->get_result();
    while ($row = $result_questions->fetch_assoc()) {
        if (!isset($questions[$row['q_id']])) {
            $questions[$row['q_id']] = [
                'id' => $row['q_id'],
                'question_text' => $row['question_text'],
                'options' => []
            ];
        }
        $questions[$row['q_id']]['options'][] = [
            'id' => $row['opt_id'],
            'option_text' => $row['option_text'],
            'is_correct' => $row['is_correct'] // Hanya untuk perhitungan skor, jangan tampilkan ke siswa saat mengerjakan
        ];
    }
    $stmt_questions->close();
} else {
    die("Gagal memuat pertanyaan kuis.");
}

// Proses submit jawaban kuis
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_kuis_jawaban'])) {
    if ($attempt_data && !$review_mode) { // Seharusnya sudah di-redirect, tapi sebagai pengaman
        $_SESSION['flash_error'] = "Anda sudah mengerjakan kuis ini.";
        header("Location: dashboard_siswa.php?page=kuis");
        exit();
    }

    $submitted_answers = $_POST['answers'] ?? []; // Format: ['question_id' => 'option_id']
    $score = 0;
    $total_questions = count($questions);
    $correct_answers = 0;

    $conn->begin_transaction();
    try {
        // Simpan attempt
        $stmt_attempt = $conn->prepare("INSERT INTO quiz_attempts (student_id, quiz_id, started_at) VALUES (?, ?, NOW())");
        if(!$stmt_attempt) throw new Exception("Gagal siapkan attempt: ".$conn->error);
        $stmt_attempt->bind_param("ii", $siswa_id, $quiz_id);
        if(!$stmt_attempt->execute()) throw new Exception("Gagal simpan attempt: ".$stmt_attempt->error);
        $attempt_id = $stmt_attempt->insert_id;
        $stmt_attempt->close();

        // Simpan jawaban dan hitung skor
        foreach ($questions as $q_id => $question) {
            $selected_option_id = isset($submitted_answers[$q_id]) ? intval($submitted_answers[$q_id]) : null;
            $is_answer_correct = 0;

            if ($selected_option_id !== null) {
                foreach ($question['options'] as $option) {
                    if ($option['id'] == $selected_option_id && $option['is_correct']) {
                        $is_answer_correct = 1;
                        $correct_answers++;
                        break;
                    }
                }
            }
            $stmt_answer = $conn->prepare("INSERT INTO quiz_answers (attempt_id, question_id, selected_option_id, is_correct) VALUES (?, ?, ?, ?)");
            if(!$stmt_answer) throw new Exception("Gagal siapkan jawaban: ".$conn->error);
            $stmt_answer->bind_param("iiii", $attempt_id, $q_id, $selected_option_id, $is_answer_correct);
            if(!$stmt_answer->execute()) throw new Exception("Gagal simpan jawaban: ".$stmt_answer->error);
            $stmt_answer->close();
        }

        if ($total_questions > 0) {
            $score = ($correct_answers / $total_questions) * 100;
        }

        // Update attempt dengan skor dan waktu selesai
        $stmt_update_attempt = $conn->prepare("UPDATE quiz_attempts SET score = ?, completed_at = NOW() WHERE id = ?");
        if(!$stmt_update_attempt) throw new Exception("Gagal siapkan update attempt: ".$conn->error);
        $stmt_update_attempt->bind_param("di", $score, $attempt_id);
        if(!$stmt_update_attempt->execute()) throw new Exception("Gagal update attempt skor: ".$stmt_update_attempt->error);
        $stmt_update_attempt->close();

        $conn->commit();
        $_SESSION['flash_success'] = "Kuis berhasil dikirim! Skor Anda: " . number_format($score, 2);
        // Redirect ke halaman hasil atau kembali ke daftar kuis
        header("Location: kerjakan_kuis.php?quiz_id=" . $quiz_id . "&review=1");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = "Terjadi kesalahan saat mengirim jawaban: " . $e->getMessage();
        error_log("Error submit kuis: " . $e->getMessage());
        header("Location: kerjakan_kuis.php?quiz_id=" . $quiz_id); // Kembali ke halaman kuis
        exit();
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $review_mode ? 'Hasil Kuis: ' : 'Kerjakan Kuis: '; echo htmlspecialchars($quiz_data['title']); ?> - Belajar Ceria SD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/lucide-static@latest/dist/lucide.min.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f0f9ff; }
        .content-card { background-color: white; border-radius: 0.75rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06); }
        .btn { padding: 0.5rem 1rem; border-radius: 0.375rem; font-weight: 500; transition: background-color 0.2s; display: inline-flex; align-items: center; }
        .btn-primary { background-color: #22c55e; color: white; }
        .btn-primary:hover { background-color: #16a34a; }
        .question-option label:hover { background-color: #f0f0f0; }
        .correct-answer { background-color: #dcfce7; border-left: 4px solid #22c55e; }
        .incorrect-answer { background-color: #fee2e2; border-left: 4px solid #ef4444; }
        .selected-answer { background-color: #e0e7ff; }
    </style>
</head>
<body class="p-4 md:p-8">
    <div class="max-w-3xl mx-auto">
        <div class="mb-6">
            <a href="dashboard_siswa.php?page=kuis" class="btn bg-slate-200 hover:bg-slate-300 text-slate-700">
                <i data-lucide="arrow-left" class="w-4 h-4 mr-2"></i>Kembali ke Daftar Kuis
            </a>
        </div>

        <div class="content-card p-6 md:p-8">
            <h1 class="text-2xl md:text-3xl font-bold text-slate-800 mb-2"><?php echo htmlspecialchars($quiz_data['title']); ?></h1>
            <p class="text-sm text-slate-500 mb-1">Oleh: Guru <?php echo htmlspecialchars($quiz_data['nama_guru']); ?></p>
            <?php if($quiz_data['time_limit_minutes'] > 0 && !$review_mode): ?>
                <p class="text-sm text-red-600 mb-4 font-medium"><i data-lucide="alarm-clock" class="w-4 h-4 inline-block mr-1"></i>Batas Waktu: <?php echo htmlspecialchars($quiz_data['time_limit_minutes']); ?> menit</p>
            <?php endif; ?>
            <div class="prose prose-sm max-w-none text-slate-600 mb-6">
                <?php echo nl2br(htmlspecialchars($quiz_data['description'])); ?>
            </div>

            <?php if (!empty($success_message) && $review_mode): ?>
                <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-md shadow-md" role="alert">
                    <p class="font-bold">Kuis Selesai!</p>
                    <p><?php echo htmlspecialchars($success_message); ?></p>
                    <?php if(isset($attempt_data['score'])): ?>
                         <p>Skor Anda: <span class="font-bold text-xl"><?php echo number_format($attempt_data['score'], 2); ?></span></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($error_message)): ?>
                <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-md shadow-md" role="alert">
                    <p class="font-bold">Error</p>
                    <p><?php echo htmlspecialchars($error_message); ?></p>
                </div>
            <?php endif; ?>


            <?php if (empty($questions)): ?>
                <p class="text-slate-600">Belum ada pertanyaan untuk kuis ini.</p>
            <?php else: ?>
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>?quiz_id=<?php echo $quiz_id; ?>">
                    <?php 
                    $question_number = 1;
                    foreach ($questions as $q_id => $question): ?>
                        <div class="mb-8 pb-6 border-b border-slate-200">
                            <p class="text-md font-semibold text-slate-700 mb-3"><?php echo $question_number++; ?>. <?php echo htmlspecialchars($question['question_text']); ?></p>
                            <div class="space-y-2">
                                <?php foreach ($question['options'] as $option): 
                                    $is_selected = ($review_mode && isset($student_answers[$q_id]) && $student_answers[$q_id]['selected_option_id'] == $option['id']);
                                    $is_correct_option = $option['is_correct'];
                                    $option_class = 'p-3 border rounded-md cursor-pointer transition-colors duration-150 flex items-center question-option';

                                    if ($review_mode) {
                                        if ($is_correct_option) {
                                            $option_class .= ' correct-answer'; // Selalu tandai jawaban benar
                                        }
                                        if ($is_selected && !$student_answers[$q_id]['is_correct']) {
                                            $option_class .= ' incorrect-answer'; // Tandai jawaban siswa yang salah
                                        } elseif ($is_selected && $student_answers[$q_id]['is_correct']){
                                            // Jika jawaban siswa benar, sudah ditandai oleh correct-answer
                                        }
                                    } elseif (!$review_mode && $is_selected) { // Saat mengerjakan dan opsi terpilih
                                        $option_class .= ' selected-answer';
                                    }
                                ?>
                                    <label for="q<?php echo $q_id; ?>_opt<?php echo $option['id']; ?>" class="<?php echo $option_class; ?>">
                                        <input type="radio" 
                                               name="answers[<?php echo $q_id; ?>]" 
                                               id="q<?php echo $q_id; ?>_opt<?php echo $option['id']; ?>" 
                                               value="<?php echo $option['id']; ?>" 
                                               class="h-4 w-4 text-indigo-600 border-gray-300 focus:ring-indigo-500 mr-3"
                                               <?php echo $review_mode ? 'disabled' : ''; ?>
                                               <?php if ($is_selected) echo 'checked'; ?>
                                               <?php if (!$review_mode) echo 'required'; ?>
                                               > 
                                        <span><?php echo htmlspecialchars($option['option_text']); ?></span>
                                        <?php if ($review_mode && $is_correct_option): ?>
                                            <i data-lucide="check" class="w-5 h-5 text-green-600 ml-auto"></i>
                                        <?php elseif ($review_mode && $is_selected && !$student_answers[$q_id]['is_correct']): ?>
                                            <i data-lucide="x" class="w-5 h-5 text-red-600 ml-auto"></i>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (!$review_mode && !$attempt_data): // Tampilkan tombol submit hanya jika belum dikerjakan dan bukan mode review ?>
                        <button type="submit" name="submit_kuis_jawaban" class="btn btn-primary w-full md:w-auto">
                            <i data-lucide="send" class="w-5 h-5 mr-2"></i>Selesai & Kirim Jawaban
                        </button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
