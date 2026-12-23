<?php
require 'db.php';
require 'functions.php';
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$exam = mockExamOpen($pdo, $user_id);
$wants_json = ($_POST['islem'] ?? '') === 'kaydet';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $posted_id = (int) ($_POST['deneme_id'] ?? 0);

    // Gönderilen deneme, öğrencinin açık denemesi olmalı
    if (!$exam || (int) $exam['id'] !== $posted_id) {
        $stmt = $pdo->prepare("SELECT id, finished_at FROM mock_exams WHERE id = ? AND user_id = ?");
        $stmt->execute([$posted_id, $user_id]);
        $own = $stmt->fetch();
        if ($wants_json) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code($own ? 409 : 403);
            echo json_encode(['ok' => false, 'bitti' => (bool) $own]);
            exit;
        }
        if ($own && $own['finished_at'] !== null) {
            // Bitmiş deneme yeniden gönderilemez; sonucu gösterilir
            header("Location: deneme_sonuc.php?id=" . (int) $own['id']);
            exit;
        }
        http_response_code(403);
        exit('Bu deneme sana ait değil.');
    }

    $posted = is_array($_POST['cevap'] ?? null) ? $_POST['cevap'] : [];
    $saved = mockExamSaveAnswers($pdo, $exam, $posted);

    if ($wants_json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $saved, 'bitti' => !$saved, 'kalan' => max(0, (int) $exam['duration_sec'] - (int) $exam['elapsed_sec'])]);
        exit;
    }

    // "Bitir": süre içinde gelen cevaplar yukarıda kaydedildi; süre dolduysa önceki kayıtlarla puanlanır
    mockExamFinish($pdo, (int) $exam['id'], $user_id);
    if (!$saved) {
        flash_set('error', 'Süre dolduğu için son gönderdiğin cevaplar sayılmadı; deneme, süre içinde kaydedilen cevaplarla puanlandı.');
    }
    header("Location: deneme_sonuc.php?id=" . (int) $exam['id']);
    exit;
}

if (!$exam) {
    header("Location: deneme.php");
    exit;
}
// Süre dolmuşsa deneme kayıtlı cevaplarla kapanır
if ((int) $exam['elapsed_sec'] >= (int) $exam['duration_sec'] + MOCK_EXAM_GRACE_SEC) {
    mockExamFinish($pdo, (int) $exam['id'], $user_id);
    flash_set('error', 'Denemenin süresi doldu; kaydedilen cevaplarınla puanlandı.');
    header("Location: deneme_sonuc.php?id=" . (int) $exam['id']);
    exit;
}

$questions = mockExamQuestions($pdo, $exam);
$answers = mockExamAnswers($exam);
$total = count($questions);
$remaining = max(0, (int) $exam['duration_sec'] - (int) $exam['elapsed_sec']);
$label = MOCK_EXAM_TYPES[$exam['exam_type']]['label'] ?? 'Deneme';

// Ders ders bölümler: [ders adı => [[no, soru], ...]]
$sections = [];
foreach ($questions as $i => $q) {
    $sections[$q['lang_name']][] = [$i + 1, $q];
}
$answered = 0;
foreach ($questions as $q) {
    if (isset($answers[(int) $q['id']])) {
        $answered++;
    }
}

$page_title = $label;
$active_nav = 'exam';
$extra_css = ['css/pages/odak.css', 'css/pages/sinav.css', 'css/pages/ders.css', 'css/pages/deneme.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body class="odak">
<header class="odak-bar">
    <div class="odak-bar__ic deneme-bar">
        <span class="odak-bar__baslik"><?= e($label) ?></span>
        <span class="deneme-bar__sayac"><span class="gorunmez">Kalan süre: </span><i class="fa-solid fa-stopwatch" aria-hidden="true"></i><span id="kalan" role="timer" data-kalan="<?= $remaining ?>"><?= e(formatDuration($remaining)) ?></span></span>
        <span class="odak-bar__konum" id="isaretli"><?= $answered ?> / <?= $total ?> işaretli</span>
        <button class="dugme dugme--firuze" type="submit" form="denemeForm">Denemeyi bitir</button>
    </div>
</header>
<main class="icerik"><div class="icerik__sinir">
    <h1 class="gorunmez"><?= e($label) ?></h1>
    <div class="izgara izgara--yan deneme">
        <aside class="deneme__yan yapisik">
            <details class="gezgin" id="gezgin">
                <summary><span>Soru gezgini</span><span class="soluk kucuk">Dolu kare: işaretli</span></summary>
                <nav class="gezgin__govde" aria-label="Soru gezgini">
                    <?php foreach ($sections as $name => $items): ?>
                        <h2><?= e($name) ?></h2>
                        <ol class="gezgin__liste">
                            <?php foreach ($items as [$no, $q]): ?>
                                <?php $is_set = isset($answers[(int) $q['id']]); ?>
                                <li><a class="gezgin__no<?= $is_set ? ' gezgin__no--dolu' : '' ?>" href="#s<?= $no ?>" data-soru="<?= (int) $q['id'] ?>" aria-label="Soru <?= $no ?>, <?= $is_set ? 'işaretli' : 'boş' ?>"><?= $no ?></a></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endforeach; ?>
                </nav>
            </details>
        </aside>

        <form class="deneme__sorular" method="post" action="deneme_coz.php" id="denemeForm" data-onay="Denemeyi bitirmek istiyor musun? Bitirdikten sonra cevaplarını değiştiremezsin.">
            <?= csrf_field() ?>
            <input type="hidden" name="deneme_id" value="<?= (int) $exam['id'] ?>">
            <input type="hidden" name="islem" value="bitir">

            <?php foreach ($sections as $name => $items): ?>
                <section class="deneme__bolum" aria-label="<?= e($name) ?>">
                    <h2><?= e($name) ?> <span class="soluk kucuk"><?= count($items) ?> soru</span></h2>
                    <?php foreach ($items as [$no, $q]): ?>
                        <?php $qid = (int) $q['id']; $current = $answers[$qid] ?? null; ?>
                        <fieldset class="soru deneme__soru" id="s<?= $no ?>" data-soru="<?= $qid ?>">
                            <legend><span class="soru__no">Soru <?= $no ?> / <?= $total ?></span></legend>
                            <?php if (trim((string) $q['code_snippet']) !== ''): ?>
                                <?php // Ek metin / öncül: öğretmenin yazdığı HTML'dir; bilerek ham basılır. ?>
                                <div class="yazi soru__kod"><?= e($q['code_snippet']) ?></div>
                            <?php endif; ?>
                            <p class="soru__kok"><?= e($q['question_text']) ?></p>
                            <?php if (!empty($q['image_url'])): ?>
                                <img class="soru__gorsel" src="<?= e($q['image_url']) ?>" alt="Soruya ait görsel">
                            <?php endif; ?>
                            <div class="soru__secenekler">
                                <?php foreach (['a', 'b', 'c', 'd', 'e'] as $opt): ?>
                                    <?php if ($opt === 'e' && trim((string) $q['option_e']) === '') { continue; } ?>
                                    <label class="secenek">
                                        <input type="radio" name="cevap[<?= $qid ?>]" value="<?= $opt ?>"<?= $current === $opt ? ' checked' : '' ?>>
                                        <span class="secenek__kutu"><span class="secenek__harf" aria-hidden="true"><?= strtoupper($opt) ?></span><span><?= e($q['option_' . $opt]) ?></span></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button class="dugme dugme--duz deneme__temizle" type="button" data-temizle hidden>Cevabı temizle</button>
                        </fieldset>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>

            <div class="sinav-alt">
                <span class="soluk kucuk" id="kayitDurumu" role="status"></span>
                <button class="dugme dugme--firuze dugme--buyuk" type="submit">Denemeyi bitir</button>
            </div>
        </form>
    </div>
</div></main>

<script>
(function () {
    var form = document.getElementById('denemeForm');
    var sayac = document.getElementById('kalan');
    var isaretli = document.getElementById('isaretli');
    var durum = document.getElementById('kayitDurumu');
    var gezgin = document.getElementById('gezgin');
    var toplam = <?= $total ?>;
    var bitis = Date.now() + parseInt(sayac.getAttribute('data-kalan'), 10) * 1000;
    var gonderildi = false;

    function ikiHane(n) { return (n < 10 ? '0' : '') + n; }

    function bitir() {
        if (gonderildi) return;
        gonderildi = true;
        form.removeAttribute('data-onay');
        form.submit();
    }

    function say() {
        var kalan = Math.max(0, Math.round((bitis - Date.now()) / 1000));
        sayac.textContent = Math.floor(kalan / 60) + ':' + ikiHane(kalan % 60);
        sayac.parentNode.classList.toggle('deneme-bar__sayac--az', kalan <= 60);
        if (kalan <= 0) bitir();
    }
    say();
    setInterval(say, 1000);

    function guncelle() {
        var dolu = 0;
        form.querySelectorAll('.deneme__soru').forEach(function (soru) {
            var secili = !!soru.querySelector('input:checked');
            if (secili) dolu++;
            var no = gezgin.querySelector('[data-soru="' + soru.getAttribute('data-soru') + '"]');
            no.classList.toggle('gezgin__no--dolu', secili);
            no.setAttribute('aria-label', 'Soru ' + no.textContent + ', ' + (secili ? 'işaretli' : 'boş'));
            soru.querySelector('[data-temizle]').hidden = !secili;
        });
        isaretli.textContent = dolu + ' / ' + toplam + ' işaretli';
        var bos = toplam - dolu;
        form.setAttribute('data-onay', (bos > 0 ? bos + ' soru boş. ' : '') + 'Denemeyi bitirmek istiyor musun? Bitirdikten sonra cevaplarını değiştiremezsin.');
    }
    guncelle();

    // Her işaretleme hemen sunucuya yazılır; sayfa yenilense de deneme kaldığı yerden sürer
    function kaydet(soruId, deger) {
        var veri = new FormData();
        veri.append('csrf_token', window.ahiCsrf());
        veri.append('deneme_id', form.elements['deneme_id'].value);
        veri.append('islem', 'kaydet');
        veri.append('cevap[' + soruId + ']', deger);
        fetch('deneme_coz.php', { method: 'POST', body: veri, credentials: 'same-origin' })
            .then(function (yanit) { return yanit.json(); })
            .then(function (sonuc) {
                if (sonuc.bitti) { window.location.href = 'deneme.php'; return; }
                durum.textContent = sonuc.ok ? 'Cevapların kaydedildi' : 'Kaydedilemedi';
            })
            .catch(function () { durum.textContent = 'Bağlantı yok; cevabın bitirirken gönderilecek'; });
    }

    form.addEventListener('change', function (e) {
        if (e.target.type !== 'radio') return;
        guncelle();
        kaydet(e.target.closest('.deneme__soru').getAttribute('data-soru'), e.target.value);
    });
    form.addEventListener('click', function (e) {
        var dugme = e.target.closest('[data-temizle]');
        if (!dugme) return;
        var soru = dugme.closest('.deneme__soru');
        soru.querySelectorAll('input:checked').forEach(function (i) { i.checked = false; });
        guncelle();
        kaydet(soru.getAttribute('data-soru'), '');
    });

    // Geniş ekranda gezgin hep açık yan sütundur; dar ekranda üstte açılır-kapanır
    var genis = window.matchMedia('(min-width: 981px)');
    function yerlestir() { gezgin.open = genis.matches; }
    yerlestir();
    genis.addEventListener('change', yerlestir);
    gezgin.querySelector('summary').addEventListener('click', function (e) { if (genis.matches) e.preventDefault(); });
    gezgin.addEventListener('click', function (e) { if (e.target.closest('.gezgin__no') && !genis.matches) gezgin.open = false; });
})();
</script>
</body>
</html>
