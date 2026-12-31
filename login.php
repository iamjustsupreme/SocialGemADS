<?php
/**
 * SocialGem Ads Platform — Unified Sign In & Create Account
 * Mirrors UniversalOnboardingScreen.tsx (Obsidian Swiss Editorial Flow:
 * 01/START identify -> 02/SIGN IN or 02/CREATE)
 */

require_once __DIR__ . '/includes/auth.php';

if (SGAuth::isLoggedIn()) {
    $next = $_GET['next'] ?? 'dashboard.php';
    if (!preg_match('/^[a-zA-Z0-9_\/\-\.\?=&]+$/', $next)) $next = 'dashboard.php';
    header('Location: ' . $next);
    exit();
}

$resetUrl = SGDB::config()['socialgem_auth']['reset_password_url'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In &mdash; SocialGem Ads</title>
  <link rel="icon" type="image/jpeg" href="https://socialgem.org/logo.jpg">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@200;300;400;500;600;700&display=swap" rel="stylesheet">
  <script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
  <script nomodule src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.js"></script>
  <style>
    html, body { background:#000000; color:#FFFFFF; font-family:'Inter', -apple-system, BlinkMacSystemFont, sans-serif; margin:0; }
    .dot-bg { background-image: radial-gradient(circle, rgba(255,255,255,0.16) 1px, transparent 1px); background-size: 20px 20px; }
    @keyframes shake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-6px)} 75%{transform:translateX(6px)} }
    .shake { animation: shake 0.25s ease; }
  </style>
</head>
<body class="min-h-screen flex flex-col relative overflow-x-hidden">
  <div class="pointer-events-none fixed inset-0 dot-bg"></div>

  <!-- Minimal Header -->
  <header class="relative z-10 flex items-center justify-between px-6 sm:px-10 py-5">
    <a href="index.php" class="flex items-center gap-2.5">
      <img src="https://socialgem.org/logo.jpg" alt="SocialGem" class="w-8 h-8 rounded-full ring-1 ring-white/30">
      <span class="text-xs font-semibold tracking-[0.2em] uppercase text-white/80">SocialGem Ads</span>
    </a>
    <span id="step-tag" class="text-[10.5px] font-semibold tracking-[0.22em] text-zinc-500">01 / START</span>
  </header>

  <main class="relative z-10 flex-1 flex items-center justify-center px-6 py-10">
    <div id="auth-container" class="w-full max-w-[390px]">

      <!-- STEP 1: IDENTIFY -->
      <div id="step-identify">
        <div class="mb-14">
          <div class="flex items-center justify-between gap-3">
            <span class="text-[52px] sm:text-[62px] font-extralight leading-none tracking-[0.06em]">YOUR</span>
            <span class="text-[11.5px] leading-4 text-zinc-400 text-right">One SocialGem account.<br>Run ads in minutes.</span>
          </div>
          <div class="flex items-center mt-0.5">
            <span class="text-[52px] sm:text-[62px] font-extralight leading-none tracking-[0.06em]">AD</span>
            <img src="https://socialgem.org/logo.jpg" alt="" class="w-11 h-11 sm:w-12 sm:h-12 rounded-full ring-1 ring-white/30 mx-2">
            <span class="text-[52px] sm:text-[62px] font-extralight leading-none tracking-[0.06em]">HUB</span>
            <svg class="w-9 h-9 ml-2.5" viewBox="0 0 24 24" fill="#007AFF">
              <path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5" />
            </svg>
          </div>
          <div class="flex items-center gap-3 mt-4">
            <div class="flex-1 h-px bg-white/20"></div>
            <span class="text-[11.5px] font-extralight tracking-[0.22em] text-zinc-400">THE SOCIAL <span class="text-[#007AFF]">ADS</span></span>
          </div>
        </div>

        <form id="form-identify" class="space-y-4">
          <div>
            <label class="block text-[11px] font-bold tracking-[0.22em] text-white mb-2 px-1.5">EMAIL OR USERNAME</label>
            <div class="h-[60px] rounded-full border border-white/50 bg-[#16161A] focus-within:border-white focus-within:bg-[#1C1C22] flex items-center pl-2.5 pr-4 transition-all shadow-[0_0_24px_rgba(255,255,255,0.12)]">
              <div class="w-10 h-10 rounded-full bg-white text-black flex items-center justify-center mr-3 flex-shrink-0">
                <ion-icon name="mail-outline" class="text-[18px]"></ion-icon>
              </div>
              <input id="input-identifier" type="text" required autocomplete="username" placeholder="you@email.com or username" class="w-full h-full bg-transparent text-[15.5px] font-medium text-white placeholder-white/45 outline-none">
            </div>
          </div>

          <p id="err-identify" class="text-xs font-semibold text-red-400 px-2 hidden"></p>

          <button id="btn-identify" type="submit" class="w-full h-[58px] rounded-full bg-white text-black pl-6 pr-2.5 flex items-center justify-between font-bold text-[13px] tracking-[0.16em] uppercase hover:bg-zinc-100 active:scale-[0.98] transition-all cursor-pointer">
            <span>Continue</span>
            <span class="w-10 h-10 rounded-full bg-black text-white flex items-center justify-center">
              <ion-icon name="arrow-forward" class="text-[18px]"></ion-icon>
            </span>
          </button>

          <p class="text-[11.5px] text-zinc-500 text-center pt-2 leading-5">
            By continuing, you agree to SocialGem&rsquo;s
            <a href="https://socialgem.net/privacy" target="_blank" class="text-white font-semibold hover:underline">Privacy</a> &amp;
            <a href="https://socialgem.net/terms" target="_blank" class="text-white font-semibold hover:underline">Terms</a>.
          </p>
        </form>
      </div>

      <!-- STEP 2A: LOGIN -->
      <div id="step-login" class="hidden">
        <button type="button" onclick="resetToIdentify()" class="inline-flex items-center gap-2.5 px-4 py-2.5 rounded-full border border-white/20 bg-[#0E0E12] mb-7 hover:border-white/50 transition-colors cursor-pointer">
          <ion-icon name="arrow-back" class="text-[16px]"></ion-icon>
          <span id="login-chip-text" class="text-[13px] font-medium"></span>
          <span class="text-[10px] font-bold tracking-[0.16em] text-zinc-400 ml-1">CHANGE</span>
        </button>

        <h1 class="text-[34px] font-extralight tracking-wide">Welcome back</h1>
        <p class="text-[13.5px] text-zinc-400 mt-1.5 mb-7">Account found &mdash; enter your password to sign in.</p>

        <form id="form-login" class="space-y-4">
          <div>
            <div class="flex items-center justify-between mb-2 px-1.5">
              <label class="text-[10.5px] font-semibold tracking-[0.2em] text-zinc-500">PASSWORD</label>
              <a href="<?php echo htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="text-[10.5px] font-bold tracking-[0.16em] text-[#007AFF] hover:underline">FORGOT?</a>
            </div>
            <div class="h-[56px] rounded-full border border-white/25 bg-[#0B0B0E] focus-within:border-white flex items-center px-5">
              <ion-icon name="lock-closed-outline" class="text-zinc-500 mr-3 text-[17px]"></ion-icon>
              <input id="input-login-password" type="password" required autocomplete="current-password" placeholder="Enter your password" class="w-full h-full bg-transparent text-[15px] text-white placeholder-zinc-600 outline-none">
            </div>
          </div>

          <p id="err-login" class="text-xs font-semibold text-red-400 px-2 hidden"></p>

          <button id="btn-login" type="submit" class="w-full h-[58px] rounded-full bg-white text-black pl-6 pr-2.5 flex items-center justify-between font-bold text-[13px] tracking-[0.16em] uppercase hover:bg-zinc-100 active:scale-[0.98] transition-all cursor-pointer">
            <span>Sign In</span>
            <span class="w-10 h-10 rounded-full bg-black text-white flex items-center justify-center">
              <ion-icon name="arrow-forward" class="text-[18px]"></ion-icon>
            </span>
          </button>
        </form>
      </div>

      <!-- STEP 2B: SIGNUP -->
      <div id="step-signup" class="hidden">
        <button type="button" onclick="resetToIdentify()" class="inline-flex items-center gap-2.5 px-4 py-2.5 rounded-full border border-white/20 bg-[#0E0E12] mb-7 hover:border-white/50 transition-colors cursor-pointer">
          <ion-icon name="arrow-back" class="text-[16px]"></ion-icon>
          <span id="signup-chip-text" class="text-[13px] font-medium"></span>
          <span class="text-[10px] font-bold tracking-[0.16em] text-zinc-400 ml-1">CHANGE</span>
        </button>

        <h1 class="text-[34px] font-extralight tracking-wide">Create account</h1>
        <p class="text-[13.5px] text-zinc-400 mt-1.5 mb-7">Set up your SocialGem &amp; advertiser account in one step.</p>

        <form id="form-signup" class="space-y-4">
          <div id="signup-username-wrap">
            <div class="flex items-center justify-between mb-2 px-1.5">
              <label class="text-[10.5px] font-semibold tracking-[0.2em] text-zinc-500">01 / USERNAME</label>
              <span id="signup-username-msg" class="text-[11px] font-semibold text-zinc-400"></span>
            </div>
            <div class="h-[56px] rounded-full border border-white/25 bg-[#0B0B0E] focus-within:border-white flex items-center px-5">
              <span class="text-zinc-500 mr-1.5 font-semibold">@</span>
              <input id="input-signup-username" type="text" placeholder="username" class="w-full h-full bg-transparent text-[15px] text-white placeholder-zinc-600 outline-none">
            </div>
          </div>

          <div id="signup-email-wrap">
            <label class="block text-[10.5px] font-semibold tracking-[0.2em] text-zinc-500 mb-2 px-1.5">01 / EMAIL</label>
            <div class="h-[56px] rounded-full border border-white/25 bg-[#0B0B0E] focus-within:border-white flex items-center px-5">
              <ion-icon name="mail-outline" class="text-zinc-500 mr-3 text-[17px]"></ion-icon>
              <input id="input-signup-email" type="email" placeholder="you@email.com" class="w-full h-full bg-transparent text-[15px] text-white placeholder-zinc-600 outline-none">
            </div>
          </div>

          <div>
            <div class="flex items-center justify-between mb-2 px-1.5">
              <label class="text-[10.5px] font-semibold tracking-[0.2em] text-zinc-500">02 / PASSWORD</label>
              <span class="text-[10px] font-semibold tracking-[0.15em] text-zinc-600">MIN. 6 CHARS</span>
            </div>
            <div class="h-[56px] rounded-full border border-white/25 bg-[#0B0B0E] focus-within:border-white flex items-center px-5">
              <ion-icon name="lock-closed-outline" class="text-zinc-500 mr-3 text-[17px]"></ion-icon>
              <input id="input-signup-password" type="password" required minlength="6" placeholder="Create a password" class="w-full h-full bg-transparent text-[15px] text-white placeholder-zinc-600 outline-none">
            </div>
          </div>

          <p id="err-signup" class="text-xs font-semibold text-red-400 px-2 hidden"></p>

          <button id="btn-signup" type="submit" class="w-full h-[58px] rounded-full bg-white text-black pl-6 pr-2.5 flex items-center justify-between font-bold text-[13px] tracking-[0.16em] uppercase hover:bg-zinc-100 active:scale-[0.98] transition-all cursor-pointer">
            <span>Create Account</span>
            <span class="w-10 h-10 rounded-full bg-black text-white flex items-center justify-center">
              <ion-icon name="arrow-forward" class="text-[18px]"></ion-icon>
            </span>
          </button>
        </form>
      </div>

    </div>
  </main>

  <script>
    let currentIdentifier = '';
    let startedWithEmail = false;
    const redirectNext = new URLSearchParams(window.location.search).get('next') || 'dashboard.php';

    function showErr(id, msg) {
      const el = document.getElementById(id);
      el.innerText = msg;
      el.classList.remove('hidden');
      const box = document.getElementById('auth-container');
      box.classList.remove('shake');
      void box.offsetWidth;
      box.classList.add('shake');
    }

    function resetToIdentify() {
      document.getElementById('step-login').classList.add('hidden');
      document.getElementById('step-signup').classList.add('hidden');
      document.getElementById('step-identify').classList.remove('hidden');
      document.getElementById('step-tag').innerText = '01 / START';
      document.getElementById('err-identify').classList.add('hidden');
      document.getElementById('err-login').classList.add('hidden');
      document.getElementById('err-signup').classList.add('hidden');
    }

    document.getElementById('form-identify').addEventListener('submit', async (e) => {
      e.preventDefault();
      const raw = document.getElementById('input-identifier').value.trim();
      const btn = document.getElementById('btn-identify');
      document.getElementById('err-identify').classList.add('hidden');
      btn.disabled = true;

      try {
        const res = await fetch('api/auth.php?action=identify', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ identifier: raw })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
          showErr('err-identify', data.error || 'Please check your email or username.');
          return;
        }
        currentIdentifier = data.identifier;
        startedWithEmail = data.is_email;
        document.getElementById('step-identify').classList.add('hidden');

        if (data.next_step === 'login') {
          document.getElementById('login-chip-text').innerText = startedWithEmail ? currentIdentifier : '@' + currentIdentifier;
          document.getElementById('step-login').classList.remove('hidden');
          document.getElementById('step-tag').innerText = '02 / SIGN IN';
          document.getElementById('input-login-password').focus();
        } else {
          document.getElementById('signup-chip-text').innerText = startedWithEmail ? currentIdentifier : '@' + currentIdentifier;
          document.getElementById('signup-username-wrap').classList.toggle('hidden', !startedWithEmail);
          document.getElementById('signup-email-wrap').classList.toggle('hidden', startedWithEmail);
          if (startedWithEmail) {
            const guess = currentIdentifier.split('@')[0].toLowerCase().replace(/[^a-z0-9_]/g, '_').slice(0, 24);
            document.getElementById('input-signup-username').value = guess.length >= 3 ? guess : guess + '_01';
          }
          document.getElementById('step-signup').classList.remove('hidden');
          document.getElementById('step-tag').innerText = '02 / CREATE';
        }
      } catch {
        showErr('err-identify', 'Unable to reach SocialGem right now.');
      } finally {
        btn.disabled = false;
      }
    });

    document.getElementById('form-login').addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('btn-login');
      document.getElementById('err-login').classList.add('hidden');
      btn.disabled = true;
      try {
        const res = await fetch('api/auth.php?action=login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            identifier: currentIdentifier,
            password: document.getElementById('input-login-password').value
          })
        });
        const data = await res.json();
        if (res.ok && data.success) {
          window.location.href = redirectNext;
        } else {
          showErr('err-login', data.error || 'Incorrect password.');
        }
      } catch {
        showErr('err-login', 'Network error. Please try again.');
      } finally {
        btn.disabled = false;
      }
    });

    document.getElementById('form-signup').addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('btn-signup');
      document.getElementById('err-signup').classList.add('hidden');
      btn.disabled = true;
      const email = startedWithEmail ? currentIdentifier : document.getElementById('input-signup-email').value.trim();
      const username = startedWithEmail ? document.getElementById('input-signup-username').value.trim() : currentIdentifier;
      try {
        const res = await fetch('api/auth.php?action=signup', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            email,
            username,
            password: document.getElementById('input-signup-password').value
          })
        });
        const data = await res.json();
        if (res.ok && data.success) {
          window.location.href = redirectNext;
        } else {
          showErr('err-signup', data.error || 'Could not create account.');
        }
      } catch {
        showErr('err-signup', 'Network error. Please try again.');
      } finally {
        btn.disabled = false;
      }
    });
  </script>
</body>
</html>
