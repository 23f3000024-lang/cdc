/* ── assets/js/timer.js ──────────────────────────────────────
   Countdown timer for quiz attempt page
   Reads window.TIMER_CFG = { seconds, submitUrl, formId }
──────────────────────────────────────────────────────────── */

(function () {
  'use strict';

  const cfg       = window.TIMER_CFG || {};
  let   remaining = parseInt(cfg.seconds) || 0;
  const timerEl   = document.getElementById('quiz-timer');
  const formId    = cfg.formId    || 'quiz-form';
  const submitUrl = cfg.submitUrl || '/examportal/quiz/submit.php';

  function format(s) {
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const sec = s % 60;
    const parts = [];
    if (h > 0) parts.push(String(h).padStart(2, '0'));
    parts.push(String(m).padStart(2, '0'));
    parts.push(String(sec).padStart(2, '0'));
    return parts.join(':');
  }

  function tick() {
    if (!timerEl) return;
    timerEl.textContent = format(remaining);

    if (remaining <= 60) timerEl.classList.add('critical');

    if (remaining <= 0) {
      clearInterval(interval);
      timerEl.textContent = '00:00';
      autoSubmit();
      return;
    }
    remaining--;
  }

  async function autoSubmit() {
    if (typeof window.submitQuiz === 'function') {
      await window.submitQuiz(true);
      return;
    }

    // Disable all inputs to prevent further changes
    document.querySelectorAll('input, select, textarea').forEach(el => {
      el.disabled = true;
    });
    // Show overlay
    const overlay = document.createElement('div');
    overlay.style.cssText = `
      position:fixed;inset:0;background:rgba(0,0,0,.8);
      display:flex;align-items:center;justify-content:center;
      z-index:9999;color:white;font-size:1.4rem;font-family:serif;text-align:center;
    `;
    overlay.innerHTML = '<div><div style="font-size:3rem;margin-bottom:1rem">⏱</div>Time is up!<br><small style="opacity:.6">Submitting your quiz…</small></div>';
    document.body.appendChild(overlay);

    // Submit via fetch with auto_submit flag
    const form = document.getElementById(formId);
    if (form) {
      window.QUIZ_SUBMITTING = true;
      const hiddenFlag = document.createElement('input');
      hiddenFlag.type  = 'hidden';
      hiddenFlag.name  = 'auto_submit';
      hiddenFlag.value = '1';
      form.appendChild(hiddenFlag);
      form.submit();
    } else {
      window.QUIZ_SUBMITTING = true;
      window.location.href = submitUrl + '?auto=1';
    }
  }

  // Sync remaining time from server-side on page load to avoid client manipulation
  // The server passes window.TIMER_CFG.seconds as a fresh value each page load
  tick(); // immediate display
  const interval = setInterval(tick, 1000);

  // Also persist remaining time to sessionStorage as backup
  window.addEventListener('beforeunload', () => {
    if (remaining > 0) {
      sessionStorage.setItem('timer_remaining_' + cfg.attemptId, remaining);
    }
  });
})();
