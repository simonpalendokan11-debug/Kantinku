document.addEventListener('DOMContentLoaded', function () {
  // 1. Dropdown Profil Aktif di Header (Pembeli & Penjual)
  const profileBtn = document.getElementById('profileMenuBtn');
  const profileDropdown = document.getElementById('profileDropdown');
  if (profileBtn && profileDropdown) {
    profileBtn.addEventListener('click', function (event) {
      event.stopPropagation();
      const isOpen = profileDropdown.classList.toggle('open');
      profileBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
    document.addEventListener('click', function (event) {
      if (!profileDropdown.contains(event.target) && event.target !== profileBtn) {
        profileDropdown.classList.remove('open');
        profileBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // 2. Toggle Peran (Pembeli -> dropdown Kelas/Status | Penjual -> dropdown Pilih Lapak) pada register.php
  const roleRadios = document.querySelectorAll('input[name="role"]');
  const kelasWrap = document.getElementById('kelasFieldWrap');
  const lapakWrap = document.getElementById('lapakFieldWrap');
  const kelasSelect = document.getElementById('kelas_unit');
  const lapakSelect = document.getElementById('lapak_unit');

  const syncRoleFields = function () {
    const selected = document.querySelector('input[name="role"]:checked');
    if (!selected) return;
    roleRadios.forEach(function (radio) {
      const card = radio.closest('.role-choice-card');
      if (card) card.classList.toggle('is-selected', radio.checked);
    });
    if (!kelasWrap || !lapakWrap) return;
    const isSeller = selected.value === 'admin';
    kelasWrap.classList.toggle('hidden', isSeller);
    lapakWrap.classList.toggle('hidden', !isSeller);
    if (kelasSelect) kelasSelect.required = !isSeller;
    if (lapakSelect) lapakSelect.required = isSeller;
  };
  if (roleRadios.length > 0) {
    roleRadios.forEach(function (r) { r.addEventListener('change', syncRoleFields); });
    syncRoleFields();
  }

  // 3. Quantity stepper (- / +)
  document.querySelectorAll('.qty-stepper').forEach(function (stepper) {
    const input = stepper.querySelector('input[type="number"]');
    const decBtn = stepper.querySelector('[data-step="dec"]');
    const incBtn = stepper.querySelector('[data-step="inc"]');
    if (!input) return;
    const min = input.min !== '' ? parseInt(input.min, 10) : 0;
    const max = input.max !== '' ? parseInt(input.max, 10) : 999;
    if (decBtn) decBtn.addEventListener('click', function () { input.value = String(Math.max(min, (parseInt(input.value || '1', 10)) - 1)); });
    if (incBtn) incBtn.addEventListener('click', function () { input.value = String(Math.min(max, (parseInt(input.value || '1', 10)) + 1)); });
  });

  // 4. Toggle show/hide password
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      const showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      btn.setAttribute('aria-label', showing ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
      btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
    });
  });

  // 5. Modal dialog (Ubah Kata Sandi, Produk, Kategori)
  const closeModal = function (modal) {
    if (!modal) return;
    const redirectUrl = modal.getAttribute('data-close-url');
    if (redirectUrl) { window.location.href = redirectUrl; return; }
    modal.classList.remove('open');
  };

  document.querySelectorAll('[data-open-modal]').forEach(function (trigger) {
    trigger.addEventListener('click', function () {
      if (profileDropdown) profileDropdown.classList.remove('open');
      const modal = document.getElementById(trigger.getAttribute('data-open-modal'));
      if (modal) modal.classList.add('open');
    });
  });

  document.querySelectorAll('[data-close-modal]').forEach(function (closer) {
    closer.addEventListener('click', function () { closeModal(closer.closest('.modal-backdrop')); });
  });

  document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
    backdrop.addEventListener('click', function (event) { if (event.target === backdrop) closeModal(backdrop); });
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      document.querySelectorAll('.modal-backdrop.open').forEach(closeModal);
      if (profileDropdown) profileDropdown.classList.remove('open');
    }
  });

  // 6. Salin nomor Virtual Account (Clipboard API + fallback textarea untuk HTTP/localhost)
  const fallbackCopyText = function (text, onSuccess) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.top = '-9999px';
    ta.style.left = '-9999px';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    try {
      ta.setSelectionRange(0, text.length);
      if (document.execCommand('copy')) {
        onSuccess();
      }
    } catch (e) {
      // Abaikan jika browser memblokir
    }
    document.body.removeChild(ta);
  };

  document.querySelectorAll('[data-copy-text]').forEach(function (copyBtn) {
    const defaultLabel = copyBtn.textContent.trim() || 'Salin No. VA';
    let resetTimer = null;
    copyBtn.addEventListener('click', function () {
      const text = copyBtn.getAttribute('data-copy-text') || '';
      if (!text) return;
      const feedbackId = copyBtn.getAttribute('data-copy-feedback');
      const feedbackEl = feedbackId ? document.getElementById(feedbackId) : null;

      const onCopied = function () {
        copyBtn.textContent = 'Tersalin!';
        copyBtn.classList.add('is-copied');
        if (feedbackEl) {
          feedbackEl.textContent = 'Tersalin!';
          feedbackEl.classList.add('visible');
        }
        if (resetTimer) clearTimeout(resetTimer);
        resetTimer = setTimeout(function () {
          copyBtn.textContent = defaultLabel;
          copyBtn.classList.remove('is-copied');
          if (feedbackEl) {
            feedbackEl.textContent = '';
            feedbackEl.classList.remove('visible');
          }
        }, 2000);
      };

      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(onCopied).catch(function () {
          fallbackCopyText(text, onCopied);
        });
      } else {
        fallbackCopyText(text, onCopied);
      }
    });
  });

  // 7. Validasi klien pelengkap: register & ubah sandi
  const regForm = document.getElementById('registerForm');
  if (regForm) {
    regForm.addEventListener('submit', function (event) {
      const nama = (document.getElementById('nama')?.value || '').trim();
      const email = (document.getElementById('email')?.value || '').trim();
      const roleVal = document.querySelector('input[name="role"]:checked')?.value || 'siswa';
      const kelasVal = document.getElementById('kelas_unit')?.value || '';
      const lapakVal = document.getElementById('lapak_unit')?.value || '';
      const pw = document.getElementById('password')?.value || '';
      const confirmPw = document.getElementById('confirm_password')?.value || '';
      const agree = document.getElementById('agree_privacy');

      if (nama.length < 3) { alert('Nama lengkap minimal 3 karakter.'); event.preventDefault(); return; }
      if (!email.includes('@')) { alert('Format email tidak valid.'); event.preventDefault(); return; }
      if (roleVal === 'siswa' && !kelasVal) { alert('Silakan pilih kelas atau status Anda.'); event.preventDefault(); return; }
      if (roleVal === 'admin' && !lapakVal) { alert('Silakan pilih lapak kantin Anda.'); event.preventDefault(); return; }
      if (pw.length < 6) { alert('Kata sandi minimal 6 karakter.'); event.preventDefault(); return; }
      if (pw !== confirmPw) { alert('Konfirmasi kata sandi tidak cocok.'); event.preventDefault(); return; }
      if (agree && !agree.checked) { alert('Anda harus menyetujui Kebijakan Privasi terlebih dahulu.'); event.preventDefault(); }
    });
  }

  const chPwdForm = document.getElementById('changePasswordForm');
  if (chPwdForm) {
    chPwdForm.addEventListener('submit', function (event) {
      const npw = document.getElementById('new_password')?.value || '';
      const cpw = document.getElementById('confirm_new_password')?.value || '';
      if (npw.length < 6) { alert('Kata sandi baru minimal 6 karakter.'); event.preventDefault(); return; }
      if (npw !== cpw) { alert('Konfirmasi kata sandi baru tidak cocok.'); event.preventDefault(); }
    });
  }

  // 8. Konfirmasi aksi data-confirm
  document.querySelectorAll('form[data-confirm]').forEach(function (formEl) {
    formEl.addEventListener('submit', function (event) {
      const msg = formEl.getAttribute('data-confirm') || 'Apakah Anda yakin melanjutkan aksi ini?';
      if (!window.confirm(msg)) event.preventDefault();
    });
  });
});

function fillDemo(email, password) {
  const emailEl = document.getElementById('email');
  const passEl = document.getElementById('password');
  if (emailEl && passEl) {
    emailEl.value = email;
    passEl.value = password;
    emailEl.focus();
  }
}
