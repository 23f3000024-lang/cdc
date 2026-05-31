/* ── assets/js/anticheat.js ──────────────────────────────────
   Anti-cheating module for quiz attempt page
   • Fullscreen enforcement
   • Tab / window-blur detection
   • Right-click & copy-paste disable
   • Webcam snapshot (optional)
   • Logs sent to /quiz/log_activity.php via fetch
──────────────────────────────────────────────────────────── */

(function () {
  'use strict';

  const cfg = window.ANTICHEAT_CFG || {};
  const quizId    = cfg.quizId    || 0;
  const attemptId = cfg.attemptId || 0;
  const logUrl    = cfg.logUrl    || '/examportal/quiz/log_activity.php';
  const snapshotUrl = cfg.snapshotUrl || '/examportal/quiz/save_snapshot.php';

  let warningShown = false;
  let cameraStream = null;
  let screenStream = null;
  let cameraVideo = null;
  let screenVideo = null;
  const lastEvidenceAt = new Map();

  // ── Logging helper ─────────────────────────────────────────
  async function logEvent(eventType, details = '', immediate = false) {
    const payload = JSON.stringify({ quiz_id: quizId, attempt_id: attemptId, event_type: eventType, details });
    if (immediate && navigator.sendBeacon) {
      navigator.sendBeacon(logUrl, new Blob([payload], { type: 'application/json' }));
      return;
    }
    try {
      await fetch(logUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: immediate
      });
    } catch (_) { /* silent – don't break quiz on log failure */ }
  }

  // ── Warning banner ─────────────────────────────────────────
  function showWarning(msg) {
    const banner = document.getElementById('cheat-warning-banner');
    if (!banner) return;
    banner.textContent = '⚠ ' + msg + ' — This has been logged.';
    banner.classList.add('show');
    if (!warningShown) { warningShown = true; }
    setTimeout(() => banner.classList.remove('show'), 4000);
  }

  function setPermissionStatus(msg, isError = false) {
    const el = document.getElementById('proctor-permission-status');
    if (!el) return;
    el.textContent = msg;
    el.style.color = isError ? 'var(--danger)' : 'rgba(255,255,255,.65)';
  }

  function stopStream(stream) {
    stream?.getTracks?.().forEach(track => track.stop());
  }

  async function bindVideo(stream) {
    const video = document.createElement('video');
    video.srcObject = stream;
    video.muted = true;
    video.playsInline = true;
    await video.play();
    return video;
  }

  async function requestCameraAccess() {
    if (!navigator.mediaDevices?.getUserMedia) {
      throw new Error('Camera capture is not supported in this browser.');
    }
    cameraStream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
      audio: false
    });
    cameraVideo = await bindVideo(cameraStream);
  }

  async function requestFullScreenShare() {
    if (!navigator.mediaDevices?.getDisplayMedia) {
      throw new Error('Screen capture is not supported in this browser.');
    }

    screenStream = await navigator.mediaDevices.getDisplayMedia({
      video: {
        displaySurface: 'monitor',
        width: { ideal: 1280 },
        height: { ideal: 720 },
        frameRate: { ideal: 5, max: 10 }
      },
      audio: false
    });

    const [track] = screenStream.getVideoTracks();
    const settings = track?.getSettings?.() || {};
    if (settings.displaySurface !== 'monitor') {
      stopStream(screenStream);
      screenStream = null;
      throw new Error('Please share your entire screen. Browser tab or window sharing is not accepted.');
    }

    track?.addEventListener('ended', () => {
      flagEvent('screen_share_stopped', 'student stopped screen sharing');
      showWarning('Screen sharing stopped');
    });

    screenVideo = await bindVideo(screenStream);
  }

  function frameFromVideo(video, maxWidth, quality) {
    if (!video || video.readyState < 2) return '';
    const ratio = video.videoHeight && video.videoWidth ? video.videoHeight / video.videoWidth : 0.75;
    const width = Math.min(maxWidth, video.videoWidth || maxWidth);
    const height = Math.max(1, Math.round(width * ratio));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    canvas.getContext('2d').drawImage(video, 0, 0, width, height);
    return canvas.toDataURL('image/jpeg', quality);
  }

  async function saveSnapshot(source, image, eventType, details = '') {
    if (!image) return;
    try {
      await fetch(snapshotUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          quiz_id: quizId,
          attempt_id: attemptId,
          source,
          event_type: eventType,
          details,
          image
        })
      });
    } catch (_) {}
  }

  async function captureEvidence(eventType, details = '') {
    const now = Date.now();
    const key = eventType + ':' + details;
    if (now - (lastEvidenceAt.get(key) || 0) < 2500) return;
    lastEvidenceAt.set(key, now);

    await Promise.allSettled([
      saveSnapshot('camera', frameFromVideo(cameraVideo, 360, 0.72), eventType, details),
      saveSnapshot('screen', frameFromVideo(screenVideo, 960, 0.52), eventType, details)
    ]);
  }

  function flagEvent(eventType, details = '', immediate = false) {
    logEvent(eventType, details, immediate);
    captureEvidence(eventType, details);
  }

  // ── Tab switch / visibility change ────────────────────────
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      flagEvent('tab_switch', 'document became hidden', true);
      showWarning('Tab switch detected');
    } else {
      showWarning('Focus returned after tab switch');
    }
  });

  // ── Window blur ────────────────────────────────────────────
  window.addEventListener('blur', () => {
    flagEvent('window_blur', 'window lost focus', true);
    showWarning('Window focus lost');
  });

  // ── Close / reload deterrence ──────────────────────────────
  window.addEventListener('beforeunload', e => {
    if (window.QUIZ_SUBMITTING) return;
    flagEvent('close_attempt', 'user attempted to close, reload, or leave the quiz window', true);
    e.preventDefault();
    e.returnValue = '';
    return '';
  });

  window.addEventListener('pagehide', () => {
    if (!window.QUIZ_SUBMITTING) {
      logEvent('page_hidden', 'quiz page was hidden or unloaded', true);
    }
  });

  // ── Right-click disable ────────────────────────────────────
  document.addEventListener('contextmenu', e => {
    e.preventDefault();
    flagEvent('right_click', '');
    showWarning('Right-click disabled during exam');
  });

  // ── Copy / Paste / Cut disable ─────────────────────────────
  ['copy', 'cut', 'paste'].forEach(ev => {
    document.addEventListener(ev, e => {
      e.preventDefault();
      flagEvent('clipboard_' + ev, '');
      showWarning('Clipboard actions disabled during exam');
    });
  });

  // ── Keyboard shortcut disable ──────────────────────────────
  document.addEventListener('keydown', e => {
    const blocked = (
      (e.ctrlKey || e.metaKey) && ['c','v','x','u','s','p','a','l','r','t','w','n'].includes(e.key.toLowerCase()) ||
      e.key === 'F12' ||
      (e.altKey && ['Tab','F4'].includes(e.key)) ||
      (e.ctrlKey && e.shiftKey && ['i','j','c'].includes(e.key.toLowerCase()))
    );
    if (blocked) {
      e.preventDefault();
      flagEvent('key_blocked', e.key);
      showWarning('Keyboard shortcut disabled during exam');
    }
  });

  // ── Fullscreen enforcement ─────────────────────────────────
  function requestFullscreen() {
    const el = document.documentElement;
    const req = el.requestFullscreen || el.webkitRequestFullscreen || el.mozRequestFullScreen;
    if (req) req.call(el).catch(() => {});
  }

  document.addEventListener('fullscreenchange', () => {
    if (!document.fullscreenElement) {
      flagEvent('fullscreen_exit', 'user exited fullscreen');
      showWarning('Please stay in fullscreen mode during the exam');
      setTimeout(requestFullscreen, 1500);
    }
  });

  // Request fullscreen on page load (needs user interaction - triggered by "Start Quiz" button)
  const startBtn = document.getElementById('enter-fullscreen-btn');
  if (startBtn) {
    startBtn.addEventListener('click', async () => {
      startBtn.disabled = true;
      startBtn.textContent = 'Checking access...';
      try {
        setPermissionStatus('Requesting front camera access...');
        if (cfg.requireCamera !== false) await requestCameraAccess();

        setPermissionStatus('Requesting full-screen sharing. Select your entire screen.');
        if (cfg.requireFullScreenShare !== false) await requestFullScreenShare();

        setPermissionStatus('Entering fullscreen...');
        requestFullscreen();

        startBtn.closest('.fullscreen-gate')?.remove();
        document.getElementById('quiz-content')?.classList.remove('hidden');
        await logEvent('quiz_started', 'anti-cheat module initialized with camera and full-screen capture');
        await captureEvidence('quiz_started', 'initial proctoring evidence');
      } catch (err) {
        stopStream(cameraStream);
        stopStream(screenStream);
        cameraStream = null;
        screenStream = null;
        cameraVideo = null;
        screenVideo = null;
        logEvent('proctor_permission_denied', err.message || 'permission denied');
        setPermissionStatus(err.message || 'Permission is required to start the exam.', true);
        startBtn.disabled = false;
        startBtn.textContent = 'Grant Access & Begin';
      }
    });
  }
})();
