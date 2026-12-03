document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('chatForm');
  const input = document.getElementById('chatInput');
  const box = document.getElementById('chatMessages');
  const send = document.getElementById('chatSend');
  const quick = document.getElementById('quickPrompts');
  if (!form || !input || !box) return;

  function scroll() { box.scrollTop = box.scrollHeight; }
  scroll();

  function bubble(text, who, links) {
    const row = document.createElement('div');
    row.className = 'chat-row ' + who;
    const avatar = document.createElement('div');
    avatar.className = 'chat-avatar ' + who;
    avatar.innerHTML = who === 'user' ? '<i class="bi bi-person-fill"></i>' : '<i class="bi bi-stars"></i>';
    row.appendChild(avatar);
    const el = document.createElement('div');
    el.className = 'chat-bubble';
    el.innerHTML = text;
    if (links && links.length) {
      const wrap = document.createElement('div');
      wrap.className = 'chat-links';
      links.forEach(function (l) {
        const a = document.createElement('a');
        a.className = 'btn btn-sm btn-outline-primary';
        a.href = l.url;
        a.innerHTML = '<i class="bi bi-box-arrow-up-right me-1"></i>' + l.label;
        wrap.appendChild(a);
      });
      el.appendChild(wrap);
    }
    row.appendChild(el);
    box.appendChild(row);
    scroll();
  }

  function escapeText(s) {
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
  }

  function linkHtml(links) {
    if (!links || !links.length) return '';
    return links.map(function (l) {
      return '<a class="btn btn-sm btn-outline-primary" href="' + l.url.replace(/"/g, '&quot;') + '"><i class="bi bi-box-arrow-up-right me-1"></i>' + escapeText(l.label) + '</a>';
    }).join('');
  }

  function sendMessage(text) {
    text = (text || '').trim();
    if (!text) return;
    const empty = box.querySelector('.chat-empty');
    if (empty) empty.remove();
    bubble(escapeText(text).replace(/\n/g, '<br>'), 'user');
    input.value = '';
    input.style.height = 'auto';
    send.disabled = true;
    const typing = document.createElement('div');
    typing.className = 'chat-row assistant';
    typing.innerHTML = '<div class="chat-bubble typing"><span></span><span></span><span></span></div>';
    box.appendChild(typing);
    scroll();

    const data = new FormData(form);
    data.set('message', text);
    fetch(form.action, { method: 'POST', body: data })
      .then(function (r) { return r.text(); })
      .then(function (txt) {
        try { return JSON.parse(txt); }
        catch (e) { throw new Error(txt.replace(/<[^>]+>/g, ' ').trim().substring(0, 200)); }
      })
      .then(function (res) {
        typing.remove();
        if (res.ok) {
          const lwrap = res.links && res.links.length
            ? '<div class="chat-links">' + res.links.map(function (l) { return '<a class="btn btn-sm btn-outline-primary" href="' + escapeText(l.url) + '"><i class="bi bi-box-arrow-up-right me-1"></i>' + escapeText(l.label) + '</a>'; }).join('') + '</div>'
            : '';
          bubble(res.answer + lwrap, 'assistant');
          if (quick && res.suggestions && res.suggestions.length) {
            quick.innerHTML = res.suggestions.map(function (s) { return '<button type="button" class="quick-chip" data-prompt="' + escapeText(s) + '">' + escapeText(s) + '</button>'; }).join('');
          }
          if (res.conversation_id) {
            const hidden = form.querySelector('[name="conversation_id"]');
            if (hidden) hidden.value = res.conversation_id;
          }
        } else {
          bubble('<strong>Could not send message.</strong><br>' + escapeText(res.error || 'Please try again.'), 'assistant');
        }
      })
      .catch(function (err) {
        typing.remove();
        bubble('<strong>Could not reach the assistant.</strong><br>' + escapeText(err.message || 'Please try again.'), 'assistant');
      })
      .finally(function () { send.disabled = false; input.focus(); });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    sendMessage(input.value);
  });
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(input.value); }
  });
  input.addEventListener('input', function () {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 140) + 'px';
  });
  document.addEventListener('click', function (e) {
    const chip = e.target.closest('.quick-chip');
    if (chip) sendMessage(chip.dataset.prompt || '');
  });
});
