<?php
session_start();
require_once 'config/google.php';

// ==========================================
// 0A. KELUAR AKUN GOOGLE (ganti akun)
// ==========================================

if (isset($_GET['keluar_google'])) {
    foreach (['google_id', 'google_email', 'google_nama', 'nama_pelanggan', 'pesanan_terakhir'] as $kunci) {
        unset($_SESSION[$kunci]);
    }
    $_SESSION['keranjang'] = [];

    header("Location: dashboard_pelanggan.php");
    exit;
}

// ==========================================
// 0B. GANTI NAMA: hapus nama lama, lalu tampilkan form
// Akun Google tetap dipakai, jadi riwayat pesanan tidak hilang.
// ==========================================

if (isset($_GET['ganti_nama'])) {
    unset($_SESSION['nama_pelanggan']);
    $_SESSION['keranjang'] = [];
    $_SESSION['level_pedas'] = 1;
    $_SESSION['jenis_kuah'] = 'Nyemek';
    $_SESSION['jenis_penyajian'] = 'Dibungkus';

    header("Location: dashboard_pelanggan.php");
    exit;
}

// ==========================================
// 1. PENGATURAN AWAL
// ==========================================

$error = "";
$google_id       = $_SESSION['google_id'] ?? '';
$google_email    = $_SESSION['google_email'] ?? '';
$sudah_google    = ($google_id !== '');
$nama_pelanggan  = $_SESSION['nama_pelanggan'] ?? '';
$sudah_login     = $sudah_google && $nama_pelanggan !== '';

// Nama awal di form = nama dari akun Google (boleh diubah pelanggan)
$nama_isi = ($nama_pelanggan !== '') ? $nama_pelanggan : ($_SESSION['google_nama'] ?? '');

$google_siap = defined('GOOGLE_CLIENT_ID') && strpos(GOOGLE_CLIENT_ID, 'ISI_') !== 0;

// ==========================================
// 2. PROSES FORM NAMA PELANGGAN (setelah login Google)
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sudah_google && !$sudah_login) {

    $nama_isi = trim($_POST['nama_pelanggan'] ?? '');

    if ($nama_isi === '') {

        $error = "Nama pelanggan wajib diisi!";

    } elseif (
        function_exists('mb_strlen')
            ? mb_strlen($nama_isi, 'UTF-8') > 100
            : strlen($nama_isi) > 100
    ) {

        $error = "Nama maksimal 100 karakter!";

    } else {

        $_SESSION['nama_pelanggan'] = $nama_isi;

        header("Location: menu.php");
        exit;

    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <title>Dashboard Pelanggan - Seblak 3 Saudara</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inria+Serif:ital,wght@0,300;0,400;0,700;1,300;1,400;1,700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">


    <style>

        * {
            font-family: 'Inria Serif', serif;
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(28px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        @keyframes floaty {
            0%, 100% {
                transform: translateY(0) rotate(0deg);
            }

            50% {
                transform: translateY(-12px) rotate(3deg);
            }
        }

        @keyframes floatySlow {
            0%, 100% {
                transform: translateY(0) rotate(0deg);
            }

            50% {
                transform: translateY(-18px) rotate(-4deg);
            }
        }

        @keyframes shine {
            0% {
                transform: translateX(-120%) skewX(-20deg);
            }

            60%, 100% {
                transform: translateX(220%) skewX(-20deg);
            }
        }

        @keyframes pulseRing {
            0% {
                box-shadow: 0 0 0 0 rgba(123, 30, 30, 0.35);
            }

            70% {
                box-shadow: 0 0 0 14px rgba(123, 30, 30, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(123, 30, 30, 0);
            }
        }

        @keyframes steam {
            0% {
                opacity: 0;
                transform: translateY(0) scale(1);
            }

            30% {
                opacity: .7;
            }

            100% {
                opacity: 0;
                transform: translateY(-28px) scale(1.4);
            }
        }

        @keyframes kenburns {
            0% {
                transform: scale(1) translate(0, 0);
            }

            100% {
                transform: scale(1.14) translate(-1.5%, -1.5%);
            }
        }

        @keyframes shake {
            0%, 100% {
                transform: translateX(0);
            }

            20% {
                transform: translateX(-6px);
            }

            40% {
                transform: translateX(6px);
            }

            60% {
                transform: translateX(-4px);
            }

            80% {
                transform: translateX(4px);
            }
        }

        @keyframes reveal {
            from {
                opacity: 0;
                transform: translateY(40px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .anim-fade-up {
            animation: fadeUp .8s cubic-bezier(.22,.9,.35,1) both;
        }

        .anim-fade-in {
            animation: fadeIn 1s ease both;
        }

        .delay-1 {
            animation-delay: .1s;
        }

        .delay-2 {
            animation-delay: .25s;
        }

        .delay-3 {
            animation-delay: .4s;
        }

        .delay-4 {
            animation-delay: .55s;
        }

        .delay-5 {
            animation-delay: .7s;
        }

        .floaty {
            animation: floaty 6s ease-in-out infinite;
        }

        .floaty-slow {
            animation: floatySlow 9s ease-in-out infinite;
        }

        .btn-shine {
            position: relative;
            overflow: hidden;
        }

        .btn-shine::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 40%;
            height: 100%;
            background: linear-gradient(
                90deg,
                transparent,
                rgba(255,255,255,.45),
                transparent
            );
            transform: translateX(-120%) skewX(-20deg);
        }

        .btn-shine:hover::after {
            animation: shine 1s ease;
        }

        .btn-shine:hover {
            animation: pulseRing 1.4s ease-out infinite;
        }

        .kenburns {
            animation: kenburns 18s ease-in-out infinite alternate;
        }

        .input-wrap {
            transition: all .25s ease;
        }

        .input-wrap:focus-within {
            border-color: #7B1E1E;
            box-shadow: 0 0 0 4px rgba(123, 30, 30, .10);
            transform: translateY(-1px);
        }

        .steam span {
            position: absolute;
            width: 6px;
            height: 6px;
            background: rgba(255,255,255,.75);
            border-radius: 9999px;
            filter: blur(1px);
            animation: steam 2.6s ease-out infinite;
        }

        .steam span:nth-child(1) {
            left: 30%;
            animation-delay: 0s;
        }

        .steam span:nth-child(2) {
            left: 50%;
            animation-delay: .6s;
        }

        .steam span:nth-child(3) {
            left: 68%;
            animation-delay: 1.2s;
        }

        .shake {
            animation: shake .45s ease;
        }

        .dots-bg {
            background-image: radial-gradient(
                rgba(123,30,30,.14) 1.5px,
                transparent 1.5px
            );
            background-size: 18px 18px;
        }

        .mobile-card {
            border-top-left-radius: 28px;
            border-top-right-radius: 28px;
            margin-top: -28px;
            position: relative;
            z-index: 10;
            box-shadow: 0 -12px 30px -12px rgba(0,0,0,.25);
            animation: reveal 0.9s cubic-bezier(.22,.9,.35,1) both;
            animation-delay: .25s;
        }

        .hero-mobile {
            height: 46vh;
            min-height: 300px;
            max-height: 460px;
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation: none !important;
                transition: none !important;
            }
        }

        @media (max-width: 380px) {
            .mobile-compact {
                padding-left: 1rem;
                padding-right: 1rem;
            }

            .mobile-title {
                font-size: 1.55rem;
                line-height: 1.2;
            }
        }

    </style>

    <link rel="stylesheet" href="assets/tema.css?v=3">
</head>


<body class="bg-[#F5F0E8] min-h-screen overflow-x-hidden">


    <!-- ====================================== -->
    <!-- HERO MOBILE -->
    <!-- ====================================== -->

    <div class="md:hidden relative hero-mobile overflow-hidden">

        <img
            src="assets/gambar%20seblak%20full%20toping.jpg"
            alt="Seblak 3 Saudara"
            class="absolute inset-0 w-full h-full object-cover kenburns"
        >

        <div class="absolute inset-0 bg-gradient-to-b from-black/55 via-black/40 to-[#F5F0E8]/95"></div>

        <div class="absolute -top-16 -left-16 w-56 h-56 rounded-full bg-[#7B1E1E]/50 blur-3xl floaty-slow"></div>

        <div class="absolute bottom-4 right-0 w-48 h-48 rounded-full bg-[#C97B4A]/50 blur-3xl floaty"></div>

        <div class="relative h-full flex flex-col items-center justify-center text-white text-center px-6 pt-6">

            <div class="relative mb-3 anim-fade-in floaty">

                <svg width="68" height="68" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">

                    <path
                        d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z"
                        stroke="white"
                        stroke-width="3"
                        fill="none"
                        stroke-linejoin="round"
                    />

                    <ellipse
                        cx="50"
                        cy="45"
                        rx="35"
                        ry="5"
                        stroke="white"
                        stroke-width="3"
                        fill="none"
                    />

                </svg>

                <div class="steam absolute -top-1 left-1/2 -translate-x-1/2 w-9 h-6">

                    <span></span>
                    <span></span>
                    <span></span>

                </div>

            </div>

            <h1 class="text-2xl font-bold anim-fade-up delay-1 tracking-wide drop-shadow">
                Seblak
            </h1>

            <h2 class="text-3xl font-bold mb-2 anim-fade-up delay-2 tracking-wide drop-shadow">
                3 Saudara
            </h2>

            <p class="italic text-sm text-white/90 anim-fade-up delay-3">
                Rasa pedas, selalu jadi cerita.
            </p>

        </div>

    </div>


    <!-- ====================================== -->
    <!-- WRAPPER UTAMA -->
    <!-- ====================================== -->

    <div class="md:grid md:grid-cols-2 md:min-h-screen">


        <!-- ================================== -->
        <!-- HERO DESKTOP -->
        <!-- ================================== -->

        <div class="relative hidden md:block overflow-hidden">

            <img
                src="assets/gambar%20seblak%20full%20toping.jpg"
                alt="Seblak 3 Saudara"
                class="absolute inset-0 w-full h-full object-cover kenburns"
            >

            <div class="absolute inset-0 bg-gradient-to-b from-black/70 via-black/45 to-black/80"></div>

            <div class="absolute -top-24 -left-24 w-72 h-72 rounded-full bg-[#7B1E1E]/40 blur-3xl floaty-slow"></div>

            <div class="absolute bottom-10 right-0 w-64 h-64 rounded-full bg-[#C97B4A]/40 blur-3xl floaty"></div>

            <div class="relative h-full flex flex-col items-center justify-center text-white px-10 text-center">

                <div class="relative mb-5 anim-fade-in floaty">

                    <svg width="96" height="96" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">

                        <path
                            d="M15 45 H85 C85 65 70 80 50 80 C30 80 15 65 15 45 Z"
                            stroke="white"
                            stroke-width="3"
                            fill="none"
                            stroke-linejoin="round"
                        />

                        <ellipse
                            cx="50"
                            cy="45"
                            rx="35"
                            ry="5"
                            stroke="white"
                            stroke-width="3"
                            fill="none"
                        />

                    </svg>

                    <div class="steam absolute -top-2 left-1/2 -translate-x-1/2 w-10 h-8">

                        <span></span>
                        <span></span>
                        <span></span>

                    </div>

                </div>

                <h1 class="text-4xl font-bold mb-1 anim-fade-up delay-1 tracking-wide">
                    Seblak
                </h1>

                <h2 class="text-5xl font-bold mb-5 anim-fade-up delay-2 tracking-wide">
                    3 Saudara
                </h2>

                <div class="w-16 h-[3px] bg-white/70 rounded-full mb-5 anim-fade-in delay-3"></div>

                <p class="italic text-2xl text-white/90 leading-snug anim-fade-up delay-3">
                    Rasa pedas,<br>selalu jadi cerita.
                </p>

                <div class="mt-8 flex gap-2 anim-fade-up delay-4">

                    <span class="text-xs px-3 py-1.5 rounded-full bg-white/15 border border-white/25 backdrop-blur">
                        🌶️ Pedas mantap
                    </span>

                    <span class="text-xs px-3 py-1.5 rounded-full bg-white/15 border border-white/25 backdrop-blur">
                        🍜 Fresh tiap hari
                    </span>

                </div>

            </div>

        </div>


        <!-- ================================== -->
        <!-- BAGIAN DASHBOARD / FORM PELANGGAN -->
        <!-- ================================== -->

        <div class="relative flex items-start md:items-center justify-center bg-[#F5F0E8]">

            <div class="absolute inset-0 dots-bg opacity-60 pointer-events-none"></div>

            <div class="relative w-full md:max-w-md bg-[#F5F0E8] mobile-card md:!mt-0 md:!rounded-none md:!shadow-none">

                <div class="w-full max-w-md mx-auto px-5 sm:px-8 pt-8 sm:pt-10 pb-10 mobile-compact">


                    <?php if ($sudah_login): ?>


                        <!-- ================================== -->
                        <!-- DASHBOARD PELANGGAN SUDAH MASUK -->
                        <!-- ================================== -->

                        <div class="mb-5 anim-fade-up">

                            <span class="inline-flex items-center gap-2 bg-[#7B1E1E] text-white text-xs font-semibold px-4 py-1.5 rounded-full shadow-lg shadow-[#7B1E1E]/20">

                                <i class="fa-solid fa-utensils text-[10px]"></i>

                                Khusus pelanggan

                            </span>

                        </div>


                        <h1 class="text-2xl sm:text-3xl font-bold text-[#1A1A1A] mb-2 anim-fade-up delay-1 mobile-title">

                            Selamat Datang!

                        </h1>


                        <p class="text-[#4A4A4A] text-sm mb-2 anim-fade-up delay-2">

                            Halo,

                            <strong>
                                <?= htmlspecialchars($nama_pelanggan, ENT_QUOTES, 'UTF-8') ?>
                            </strong>!

                        </p>


                        <p class="text-[#4A4A4A] text-sm mb-8 leading-relaxed anim-fade-up delay-2">

                            Selamat datang kembali di Seblak 3 Saudara.
                            Silakan pilih menu yang ingin kamu lakukan.

                        </p>


                        <!-- TOMBOL MULAI PESAN -->

                        <a
                            href="menu.php"
                            class="btn-shine w-full bg-[#7B1E1E] hover:bg-[#5E1616] text-white font-semibold py-3 rounded-xl transition-all duration-300 hover:-translate-y-0.5 active:translate-y-0 shadow-lg shadow-[#7B1E1E]/25 flex items-center justify-center gap-2 mb-4 anim-fade-up delay-3"
                        >

                            <i class="fa-solid fa-bowl-food"></i>

                            <span>Mulai Pesan</span>

                            <i class="fa-solid fa-arrow-right text-sm"></i>

                        </a>


                        <!-- TOMBOL STATUS PESANAN -->

                        <a
                            href="status_pesanan.php"
                            class="w-full border-2 border-[#7B1E1E] text-[#7B1E1E] font-semibold py-3 rounded-xl flex items-center justify-center gap-2 hover:bg-[#7B1E1E] hover:text-white transition-all anim-fade-up delay-4"
                        >

                            <i class="fa-solid fa-clock"></i>

                            <span>Lihat Status Pesanan</span>

                        </a>


                        <!-- TOMBOL GANTI NAMA -->

                        <a
                            href="dashboard_pelanggan.php?ganti_nama=1"
                            onclick="return confirm('Ganti nama? Keranjang saat ini akan dikosongkan. Pesanan yang sudah dibuat tetap aman.')"
                            class="w-full mt-3 text-[#7B1E1E] text-sm font-semibold py-2 rounded-xl flex items-center justify-center gap-2 hover:underline anim-fade-up delay-5"
                        >

                            <i class="fa-solid fa-user-pen"></i>

                            <span>Ganti Nama</span>

                        </a>

                        <a
                            href="dashboard_pelanggan.php?keluar_google=1"
                            onclick="return confirm('Keluar dari akun Google ini? Keranjang saat ini akan dikosongkan.')"
                            class="w-full text-gray-500 text-xs font-semibold py-2 rounded-xl flex items-center justify-center gap-2 hover:underline"
                        >
                            <i class="fa-brands fa-google"></i>
                            <span>Keluar akun Google (<?= htmlspecialchars($google_email, ENT_QUOTES, 'UTF-8') ?>)</span>
                        </a>


                        <!-- FOOTER -->

                        <p class="text-center text-xs text-[#8A8A8A] mt-7 anim-fade-in delay-5">

                            © <?= date('Y') ?> Seblak 3 Saudara

                        </p>


                    <?php else: ?>


                        <!-- ================================== -->
                        <!-- FORM NAMA PELANGGAN -->
                        <!-- ================================== -->

                        <div class="mb-5 anim-fade-up">

                            <span class="inline-flex items-center gap-2 bg-[#7B1E1E] text-white text-xs font-semibold px-4 py-1.5 rounded-full shadow-lg shadow-[#7B1E1E]/20">

                                <i class="fa-solid fa-utensils text-[10px]"></i>

                                Khusus pelanggan

                            </span>

                        </div>


                        <h1 class="text-2xl sm:text-3xl font-bold text-[#1A1A1A] mb-2 anim-fade-up delay-1 mobile-title">

                            Selamat Datang!

                        </h1>


                        <p class="text-[#4A4A4A] text-sm mb-7 leading-relaxed anim-fade-up delay-1">

                            <?= $sudah_google ? 'Tinggal satu langkah lagi: konfirmasi nama kamu untuk mulai memesan' : 'Silakan masuk untuk mulai memesan' ?> Seblak 3 Saudara.

                        </p>


                        <!-- PESAN ERROR -->

                        <?php if ($error): ?>

                            <div class="shake bg-red-100 border border-red-300 text-red-700 text-sm p-3 rounded-xl mb-5 flex items-start gap-2">

                                <i class="fa-solid fa-circle-exclamation mt-0.5"></i>

                                <span>

                                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>

                                </span>

                            </div>

                        <?php endif; ?>


                        <?php if (!$sudah_google): ?>

                        <!-- MASUK DENGAN GOOGLE -->

                        <div class="anim-fade-up delay-2">

                            <p class="text-sm text-[#4A4A4A] mb-5 leading-relaxed">

                                Masuk dengan akun Google dulu supaya riwayat pesananmu tersimpan dan bisa dilihat dari HP mana pun.

                            </p>

                            <?php if (!$google_siap): ?>
                                <div class="bg-yellow-50 border border-yellow-300 text-yellow-800 text-xs p-3 rounded-xl mb-4">
                                    Login Google belum diatur. Isi <strong>GOOGLE_CLIENT_ID</strong> di <code>config/google.php</code>.
                                </div>
                            <?php else: ?>
                                <script src="https://accounts.google.com/gsi/client" async defer></script>

                                <div id="g_id_onload"
                                     data-client_id="<?= htmlspecialchars(GOOGLE_CLIENT_ID, ENT_QUOTES, 'UTF-8') ?>"
                                     data-callback="masukGoogle"
                                     data-auto_prompt="false"></div>

                                <div class="flex justify-center">
                                    <div class="g_id_signin"
                                         data-type="standard"
                                         data-shape="pill"
                                         data-theme="outline"
                                         data-size="large"
                                         data-text="signin_with"
                                         data-logo_alignment="left"
                                         data-locale="id"></div>
                                </div>

                                <p id="galatGoogle" class="text-center text-xs text-red-600 mt-3 hidden"></p>

                                <script>
                                    function masukGoogle(respon) {
                                        fetch('google_login.php', {
                                            method: 'POST',
                                            headers: { 'Content-Type': 'application/json' },
                                            body: JSON.stringify({ credential: respon.credential })
                                        })
                                        .then(function (r) { return r.json(); })
                                        .then(function (d) {
                                            if (d.ok) {
                                                window.location.href = 'dashboard_pelanggan.php';
                                            } else {
                                                var el = document.getElementById('galatGoogle');
                                                el.textContent = d.pesan || 'Login Google gagal.';
                                                el.classList.remove('hidden');
                                            }
                                        })
                                        .catch(function () {
                                            var el = document.getElementById('galatGoogle');
                                            el.textContent = 'Tidak bisa terhubung ke server.';
                                            el.classList.remove('hidden');
                                        });
                                    }
                                </script>
                            <?php endif; ?>

                        </div>

                        <?php else: ?>

                        <!-- AKUN GOOGLE YANG DIPAKAI -->

                        <div class="flex items-center justify-between gap-3 bg-[#FDF6F0] border border-[#EAD9CF] rounded-xl px-4 py-3 mb-5 text-xs anim-fade-up delay-2">
                            <span class="min-w-0 truncate"><i class="fa-brands fa-google text-[#7B1E1E] mr-2"></i><?= htmlspecialchars($google_email, ENT_QUOTES, 'UTF-8') ?></span>
                            <a href="dashboard_pelanggan.php?keluar_google=1" class="shrink-0 font-bold text-[#7B1E1E] hover:underline">Ganti akun</a>
                        </div>

                        <!-- FORM NAMA -->

                        <form method="POST" action="" class="anim-fade-up delay-2">

                            <div class="mb-7">

                                <label class="block text-xs font-semibold text-[#6B6B6B] mb-1.5 ml-1">

                                    Nama pelanggan

                                </label>

                                <div class="input-wrap flex items-center bg-white border border-gray-200 rounded-xl px-4 py-3">

                                    <i class="fa-regular fa-user text-gray-400 mr-3"></i>

                                    <input
                                        type="text"
                                        name="nama_pelanggan"
                                        placeholder="Masukkan nama kamu"
                                        value="<?= htmlspecialchars($nama_isi, ENT_QUOTES, 'UTF-8') ?>"
                                        maxlength="100"
                                        autocomplete="name"
                                        class="w-full outline-none text-sm text-gray-700 placeholder-gray-400 bg-transparent"
                                        required
                                    >

                                </div>

                            </div>

                            <!-- TOMBOL LANJUTKAN -->

                            <button
                                type="submit"
                                class="btn-shine w-full bg-[#7B1E1E] hover:bg-[#5E1616] text-white font-semibold py-3 rounded-xl transition-all duration-300 hover:-translate-y-0.5 active:translate-y-0 shadow-lg shadow-[#7B1E1E]/25 flex items-center justify-center gap-2"
                            >

                                <span>Lanjutkan</span>

                                <i class="fa-solid fa-arrow-right text-sm"></i>

                            </button>

                        </form>

                        <?php endif; ?>


                        <!-- FOOTER -->

                        <p class="text-center text-xs text-[#8A8A8A] mt-7 anim-fade-in delay-4">

                            © <?= date('Y') ?> Seblak 3 Saudara

                        </p>


                    <?php endif; ?>


                </div>

            </div>


            <!-- ================================== -->
            <!-- DEKORASI DESKTOP -->
            <!-- ================================== -->

            <div class="hidden md:block absolute bottom-4 right-6 opacity-70 floaty-slow pointer-events-none">

                <svg width="120" height="100" viewBox="0 0 120 100" fill="none" xmlns="http://www.w3.org/2000/svg">

                    <path
                        d="M70 90 C70 60 90 40 110 30"
                        stroke="#7B1E1E"
                        stroke-width="1.5"
                        fill="none"
                    />

                    <path
                        d="M85 55 C85 50 90 45 95 45 C95 50 90 55 85 55 Z"
                        fill="#7B1E1E"
                        opacity="0.5"
                    />

                    <path
                        d="M90 65 C90 60 95 55 100 55 C100 60 95 65 90 65 Z"
                        fill="#7B1E1E"
                        opacity="0.5"
                    />

                    <path
                        d="M78 70 C75 68 72 68 70 70 C72 72 75 72 78 70 Z"
                        fill="#7B1E1E"
                        opacity="0.5"
                    />

                    <path
                        d="M95 45 C98 40 103 38 108 40 C105 45 100 47 95 45 Z"
                        fill="#7B1E1E"
                        opacity="0.5"
                    />

                    <path
                        d="M40 85 C50 70 60 65 75 70 C70 85 55 90 40 85 Z"
                        stroke="#7B1E1E"
                        stroke-width="1.5"
                        fill="none"
                    />

                    <path
                        d="M40 85 L35 88"
                        stroke="#7B1E1E"
                        stroke-width="1.5"
                        stroke-linecap="round"
                    />

                    <path
                        d="M60 20 L62 25 L67 25 L63 28 L65 33 L60 30 L55 33 L57 28 L53 25 L58 25 Z"
                        fill="#7B1E1E"
                        opacity="0.6"
                    />

                    <circle
                        cx="75"
                        cy="15"
                        r="1.5"
                        fill="#7B1E1E"
                        opacity="0.6"
                    />

                </svg>

            </div>

        </div>

    </div>


</body>

</html>