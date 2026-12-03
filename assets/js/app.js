document.addEventListener('DOMContentLoaded', function () {
  const sidebar = document.getElementById('appSidebar');
  const overlay = document.querySelector('.sidebar-overlay');

  document.querySelectorAll('[data-sidebar-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      sidebar.classList.add('open');
      overlay.classList.add('show');
    });
  });
  document.querySelectorAll('[data-sidebar-close]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      sidebar.classList.remove('open');
      overlay.classList.remove('show');
    });
  });

  if (sidebar) {
    const KEY = 'ml:sidebarScroll';
    const save = function () {
      try { sessionStorage.setItem(KEY, String(sidebar.scrollTop)); } catch (e) {}
    };
    const restore = function () {
      let saved = null;
      try { saved = sessionStorage.getItem(KEY); } catch (e) {}
      if (saved !== null) {
        sidebar.scrollTop = parseInt(saved, 10) || 0;
        return;
      }
      const active = sidebar.querySelector('.nav-link-item.active');
      if (active) {
        sidebar.scrollTop = Math.max(0, active.offsetTop - sidebar.clientHeight / 2 + active.offsetHeight / 2);
      }
    };
    requestAnimationFrame(restore);
    let timer = null;
    sidebar.addEventListener('scroll', function () {
      if (timer) return;
      timer = setTimeout(function () { timer = null; save(); }, 150);
    }, { passive: true });
    window.addEventListener('beforeunload', save);
    sidebar.querySelectorAll('a.nav-link-item').forEach(function (link) {
      link.addEventListener('click', function () {
        save();
        if (window.innerWidth < 992) {
          sidebar.classList.remove('open');
          if (overlay) overlay.classList.remove('show');
        }
      });
    });
  }

  const convList = document.querySelector('.chat-conv-list');
  if (convList) {
    const CHAT_KEY = 'ml:chatListScroll';
    const saveChat = function () {
      try { sessionStorage.setItem(CHAT_KEY, String(convList.scrollTop)); } catch (e) {}
    };
    try {
      const savedChat = sessionStorage.getItem(CHAT_KEY);
      if (savedChat !== null) convList.scrollTop = parseInt(savedChat, 10) || 0;
    } catch (e) {}
    convList.addEventListener('scroll', saveChat, { passive: true });
    convList.querySelectorAll('.chat-conv-item').forEach(function (item) {
      item.addEventListener('click', function () {
        saveChat();
        const panel = document.querySelector('.chat-sidebar');
        if (panel) panel.classList.remove('open');
      });
    });
  }

  document.querySelectorAll('[data-chat-open]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const panel = document.querySelector('.chat-sidebar');
      if (panel) panel.classList.add('open');
    });
  });
  document.querySelectorAll('[data-chat-close]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const panel = document.querySelector('.chat-sidebar');
      if (panel) panel.classList.remove('open');
    });
  });

  document.querySelectorAll('form.confirm-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      const message = form.dataset.confirm || 'Are you sure? This action cannot be undone.';
      if (!window.confirm(message)) event.preventDefault();
    });
  });

  document.querySelectorAll('.toast-hide').forEach(function (toast) {
    const instance = bootstrap.Toast.getOrCreateInstance(toast, { delay: 4000 });
    instance.show();
  });

  document.addEventListener('click', function (event) {
    const btn = event.target.closest('.slot-btn');
    if (!btn) return;
    document.querySelectorAll('.slot-btn').forEach(function (b) { b.classList.remove('active'); });
    btn.classList.add('active');
    const input = document.getElementById('appointment_time');
    if (input) input.value = btn.dataset.time;
  });

  const dateInput = document.getElementById('appointment_date');
  const doctorSelect = document.getElementById('doctor_id');
  const slotContainer = document.getElementById('slotContainer');
  if (dateInput && doctorSelect && slotContainer) {
    let timer;
    const loadSlots = function () {
      const date = dateInput.value;
      const doctorId = doctorSelect.value;
      if (!date || !doctorId) {
        slotContainer.innerHTML = '<div class="text-muted small">Select a doctor and date to see available times.</div>';
        return;
      }
      slotContainer.innerHTML = '<div class="text-muted small"><span class="spinner-border spinner-border-sm me-2"></span>Checking availability...</div>';
      const timeField = document.getElementById('appointment_time');
      if (timeField) timeField.value = '';
      clearTimeout(timer);
      timer = setTimeout(function () {
        const params = new URLSearchParams({ action: 'slots', doctor_id: doctorId, date: date });
        fetch(window.MEDILINK_SLOT_URL || '', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: params })
          .then(function (r) { return r.text(); })
          .then(function (html) { slotContainer.innerHTML = html; })
          .catch(function () { slotContainer.innerHTML = '<div class="text-danger small">Could not load slots. Please refresh.</div>'; });
      }, 180);
    };
    dateInput.addEventListener('change', loadSlots);
    doctorSelect.addEventListener('change', loadSlots);
  }
});
