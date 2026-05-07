/**
 * AUTH GUARD untuk halaman materi
 * Pakai: tambahkan tag berikut di paling atas <head> tiap file materi:
 *   <script src="/member/auth-guard.js"></script>
 *
 * Cara kerja:
 *   1. Sembunyikan body (visibility:hidden) saat halaman load
 *   2. Cek token member di localStorage / URL ?t=
 *   3. Validate ke /api/member-validate.php
 *   4. Kalau valid: tampilkan body + tambah floating "Kembali ke Dashboard" button
 *   5. Kalau invalid: redirect ke /member/ (atau homepage)
 */

(function () {
  // Hide body sampai validasi selesai (anti-flash content)
  var styleEl = document.createElement('style');
  styleEl.textContent = 'body{visibility:hidden!important}';
  styleEl.id = '__pdgg_hide_body';
  document.head.appendChild(styleEl);

  function showBody() {
    var s = document.getElementById('__pdgg_hide_body');
    if (s) s.remove();
  }

  function redirectToLogin() {
    location.replace('/member/login.html');
  }

  function getToken() {
    // Backward compat: kalau ada ?t= di URL, dipakai untuk one-click login
    // (server akan auto-create session). Setelah itu nggak perlu lagi.
    try {
      var p = new URLSearchParams(location.search);
      var fromUrl = p.get('t');
      if (fromUrl) return fromUrl;
    } catch (_) {}
    return '';
  }

  function injectFloatingDashboardBtn(memberName, paket) {
    var btn = document.createElement('a');
    btn.href = '/member/';
    btn.textContent = '← Dashboard';
    btn.style.cssText = [
      'position:fixed', 'top:12px', 'right:12px', 'z-index:99999',
      'background:#000', 'color:#FFE500', 'padding:8px 14px',
      'border-radius:8px', 'border:2px solid #000', 'font-family:system-ui,sans-serif',
      'font-size:13px', 'font-weight:700', 'text-decoration:none',
      'box-shadow:0 2px 8px rgba(0,0,0,0.2)',
    ].join(';');
    btn.title = memberName ? ('Logged in as ' + memberName + ' (' + paket + ')') : 'Member';
    document.body.appendChild(btn);
  }

  // Validate via session cookie (auto-included via credentials: 'same-origin')
  // atau via ?t= di URL (kalau dari magic link admin)
  var token = getToken();
  var url = '/api/member-validate.php' + (token ? '?t=' + encodeURIComponent(token) : '');

  fetch(url, { cache: 'no-store', credentials: 'same-origin' })
    .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j, status: r.status }; }); })
    .then(function (res) {
      if (res.json && res.json.ok) {
        showBody();
        if (document.body) {
          injectFloatingDashboardBtn(res.json.member.nama, res.json.member.paket);
        } else {
          document.addEventListener('DOMContentLoaded', function () {
            injectFloatingDashboardBtn(res.json.member.nama, res.json.member.paket);
          });
        }
      } else {
        // Belum login / session habis → ke login form
        redirectToLogin();
      }
    })
    .catch(function () {
      showBody();
      var msg = document.createElement('div');
      msg.textContent = '⚠️ Tidak bisa validasi akses. Cek koneksi & refresh.';
      msg.style.cssText = 'position:fixed;top:0;left:0;right:0;background:#FFE500;color:#000;padding:10px;text-align:center;font-family:system-ui;font-weight:700;z-index:99999;';
      document.body.insertBefore(msg, document.body.firstChild);
    });
})();
