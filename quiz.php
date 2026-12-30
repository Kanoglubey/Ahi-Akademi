<?php
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$chapter_id = (int) ($_GET['chapter_id'] ?? 0);

$stmt = $pdo->prepare("SELECT id, language_id, title FROM chapters WHERE id = ?");
$stmt->execute([$chapter_id]);
$chapter = $stmt->fetch();
if (!$chapter) {
    header("Location: index.php");
    exit;
}
$back_url = 'index.php?lang_id=' . (int) $chapter['language_id'];

if (!canOpenChapter($pdo, $user_id, $chapter_id)) {
    flash_set('error', 'Bu test kilitli. Önce önceki konuların testini geç; konu anlatımını şimdi de okuyabilirsin.');
    header("Location: $back_url");
    exit;
}

$stmt = $pdo->prepare("SELECT id, question_text, code_snippet, image_url, option_a, option_b, option_c, option_d, option_e
                       FROM questions WHERE chapter_id = ? AND style = 'konu' ORDER BY id");
$stmt->execute([$chapter_id]);
$sorular = $stmt->fetchAll();

// Hata telafisi: yalnızca son denemede yanlış yapılan sorular. Liste adres çubuğundan değil,
// sunucudaki son deneme kaydından gelir.
$is_retry = isset($_GET['retry']);
if ($is_retry) {
    $wrong = $_SESSION['quiz_last'][$chapter_id]['wrong'] ?? [];
    $sorular = array_values(array_filter($sorular, fn($q) => in_array((int) $q['id'], $wrong, true)));
    if (!$sorular) {
        header("Location: quiz.php?chapter_id=$chapter_id");
        exit;
    }
}

// Sunulan soru kümesi oturuma yazılır; sonuç sayfası yalnızca bu kümeyi puanlar.
if ($sorular) {
    $_SESSION['quiz_pending'][$chapter_id] = [
        'ids' => array_map(fn($q) => (int) $q['id'], $sorular),
        'mode' => $is_retry ? 'retry' : 'full',
    ];
} else {
    unset($_SESSION['quiz_pending'][$chapter_id]);
}

$total = count($sorular);
$lesson_url = 'lesson.php?chapter_id=' . $chapter_id;

$page_title = 'Konu testi: ' . $chapter['title'];
$extra_css = ['css/pages/odak.css', 'css/pages/sinav.css', 'css/pages/ders.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body class="odak odak--dar">
<header class="odak-bar">
    <div class="odak-bar__ic">
        <a class="geri" href="<?= e($lesson_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Konuya dön</a>
        <span class="odak-bar__baslik"><?= e($chapter['title']) ?></span>
        <?php if ($total): ?>
            <span class="odak-bar__konum" id="konum" aria-live="polite">Soru 1 / <?= $total ?></span>
            <div class="ilerleme ilerleme--ince" aria-hidden="true"><span id="ilerleme" style="width:<?= (int) round(100 / $total) ?>%"></span></div>
        <?php endif; ?>
    </div>
</header>
<main class="icerik icerik--dar"><div class="icerik__sinir">
    <?php if (!$total): ?>
        <div class="bos">
            <h1>Bu konunun testi henüz hazırlanmadı</h1>
            <p>Sorular eklendiğinde teste buradan girebilirsin. Bu konu, sonraki konuları kilitlemez.</p>
            <div class="sira">
                <a class="dugme dugme--ana" href="<?= e($back_url) ?>">Konulara dön</a>
                <a class="dugme" href="<?= e($lesson_url) ?>">Konuyu yeniden oku</a>
            </div>
        </div>
    <?php else: ?>
        <header class="sinav-bas">
            <h1 class="gorunmez">Konu testi: <?= e($chapter['title']) ?></h1>
            <?php if ($is_retry): ?>
                <div class="uyari uyari--bilgi"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Yalnızca son denemede yanlış yaptığın <?= $total ?> soruyu yeniden çözüyorsun. Düzelttiklerin puanına eklenir.</span></div>
            <?php endif; ?>
        </header>

        <form action="result.php" method="post" id="sinavForm">
            <?= csrf_field() ?>
            <input type="hidden" name="chapter_id" value="<?= $chapter_id ?>">

            <?php foreach ($sorular as $index => $soru): ?>
                <fieldset class="soru" data-soru="<?= $index ?>"<?= $index === 0 ? '' : ' hidden' ?>>
                    <?php // Sıra KPSS düzeninde: ek metin / öncül, soru kökü, görsel, şıklar. ?>
                    <legend tabindex="-1"><span class="gorunmez">Soru <?= $index + 1 ?> / <?= $total ?></span></legend>

                    <?php if (trim((string) $soru['code_snippet']) !== ''): ?>
                        <?php // Ek metin / öncül düz metindir; satır sonları CSS ile korunur. ?>
                        <div class="yazi soru__kod"><?= e($soru['code_snippet']) ?></div>
                    <?php endif; ?>

                    <p class="soru__kok"><?= e($soru['question_text']) ?></p>

                    <?php if (!empty($soru['image_url'])): ?>
                        <img class="soru__gorsel" src="<?= e($soru['image_url']) ?>" alt="Soruya ait görsel">
                    <?php endif; ?>

                    <div class="soru__secenekler">
                        <?php // E şıkkı yalnızca dolu olan sorularda gösterilir ?>
                        <?php foreach (['a', 'b', 'c', 'd', 'e'] as $opt): ?>
                            <?php if ($opt === 'e' && trim((string) $soru['option_e']) === '') { continue; } ?>
                            <label class="secenek">
                                <input type="radio" name="cevap[<?= (int) $soru['id'] ?>]" value="<?= $opt ?>">
                                <span class="secenek__kutu"><span class="secenek__harf" aria-hidden="true"><?= strtoupper($opt) ?></span><span><?= e($soru['option_' . $opt]) ?></span></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="sinav-alt">
                        <?php if ($index > 0): ?>
                            <button type="button" class="dugme" data-git="<?= $index - 1 ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Önceki</button>
                        <?php endif; ?>
                        <?php if ($index < $total - 1): ?>
                            <button type="button" class="dugme dugme--ana" data-git="<?= $index + 1 ?>">Sonraki<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                        <?php else: ?>
                            <button type="submit" class="dugme dugme--firuze" id="bitir">Testi bitir</button>
                        <?php endif; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
        </form>
    <?php endif; ?>
</div></main>

<?php if ($total): ?>
<dialog class="pencere" id="bosSoruPenceresi" aria-labelledby="bosSoruBaslik">
    <div class="pencere__bas"><h2 id="bosSoruBaslik">Boş soru var</h2></div>
    <div class="pencere__govde"><p id="bosSoruMetin"></p><p class="soluk kucuk">Boş bırakılan sorular yanlış sayılır.</p></div>
    <div class="pencere__alt">
        <button class="dugme" type="button" id="bosSoruyaDon">Boş soruya dön</button>
        <button class="dugme dugme--firuze" type="button" id="yineDeBitir">Yine de bitir</button>
    </div>
</dialog>

<script>
(function () {
    var form = document.getElementById('sinavForm');
    var sorular = Array.prototype.slice.call(form.querySelectorAll('.soru'));
    var toplam = sorular.length;
    var konum = document.getElementById('konum');
    var cubuk = document.getElementById('ilerleme');
    var pencere = document.getElementById('bosSoruPenceresi');
    var onaylandi = false;

    function goster(i) {
        sorular.forEach(function (s, n) { s.hidden = n !== i; });
        konum.textContent = 'Soru ' + (i + 1) + ' / ' + toplam;
        cubuk.style.width = Math.round((i + 1) / toplam * 100) + '%';
        sorular[i].querySelector('legend').focus();
        window.scrollTo(0, 0);
    }

    function bosSorular() {
        return sorular.filter(function (s) { return !s.querySelector('input:checked'); });
    }

    form.addEventListener('click', function (e) {
        var dugme = e.target.closest('[data-git]');
        if (dugme) goster(parseInt(dugme.getAttribute('data-git'), 10));
    });

    form.addEventListener('submit', function (e) {
        var bos = bosSorular();
        if (bos.length && !onaylandi) {
            e.preventDefault();
            document.getElementById('bosSoruMetin').textContent = bos.length + ' soru boş. Yine de bitirmek istiyor musun?';
            pencere.showModal();
            return;
        }
        var bitir = document.getElementById('bitir');
        bitir.disabled = true;
        bitir.textContent = 'Değerlendiriliyor…';
    });

    document.getElementById('bosSoruyaDon').addEventListener('click', function () {
        pencere.close();
        goster(sorular.indexOf(bosSorular()[0]));
    });
    document.getElementById('yineDeBitir').addEventListener('click', function () {
        onaylandi = true;
        pencere.close();
        form.requestSubmit();
    });

    // Geri tuşuyla dönülürse düğme kilitli kalmasın
    window.addEventListener('pageshow', function () {
        var bitir = document.getElementById('bitir');
        bitir.disabled = false;
        bitir.textContent = 'Testi bitir';
        onaylandi = false;
    });
})();
</script>
<?php endif; ?>
</body>
</html>
