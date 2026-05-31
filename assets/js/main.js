/* ── assets/js/main.js ────────────────────────────────────────
   General UI helpers: tabs, modals, alerts, flash messages
──────────────────────────────────────────────────────────── */

// ── Tabs ──────────────────────────────────────────────────────
document.querySelectorAll('.tab-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const group = btn.closest('.tab-group') || document;
    group.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    group.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    const target = document.getElementById(btn.dataset.tab);
    if (target) target.classList.add('active');
  });
});

// ── Modals ────────────────────────────────────────────────────
function openModal(id) {
  document.getElementById(id)?.classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeModal(id) {
  document.getElementById(id)?.classList.remove('open');
  document.body.style.overflow = '';
}

document.querySelectorAll('[data-open-modal]').forEach(el => {
  el.addEventListener('click', () => openModal(el.dataset.openModal));
});
document.querySelectorAll('[data-close-modal]').forEach(el => {
  el.addEventListener('click', () => closeModal(el.dataset.closeModal));
});
document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
  backdrop.addEventListener('click', e => {
    if (e.target === backdrop) closeModal(backdrop.id);
  });
});

// ── Flash message auto-dismiss ────────────────────────────────
document.querySelectorAll('.alert[data-autohide]').forEach(el => {
  setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 400); },
    parseInt(el.dataset.autohide) || 4000);
});

// ── Confirm dialogs ───────────────────────────────────────────
document.querySelectorAll('[data-confirm]').forEach(el => {
  el.addEventListener('click', e => {
    if (!confirm(el.dataset.confirm)) e.preventDefault();
  });
});

// ── Dynamic option builder (admin question form) ──────────────
const questionForms = Array.from(document.querySelectorAll('[data-question-form]'));
document.querySelectorAll('select[name="type"]').forEach(select => {
  const form = select.closest('form');
  if (form && !questionForms.includes(form)) questionForms.push(form);
});

questionForms.forEach(form => {
  const addOptBtn = form.querySelector('[data-add-option], #add-option-btn');
  const container = form.querySelector('[data-options-container], #options-container');
  if (!addOptBtn || !container) return;

  let optCount = container ? container.querySelectorAll('.option-row').length : 0;

  const reindexOptions = () => {
    if (!container) return;
    container.querySelectorAll('.option-row').forEach((row, idx) => {
      const textInput = row.querySelector('input[name="options[]"]');
      const correctInput = row.querySelector('input[name="correct_options[]"]');
      if (textInput) textInput.placeholder = `Option ${idx + 1}`;
      if (correctInput) correctInput.value = String(idx);

      const preview = row.nextElementSibling?.classList.contains('option-media-preview')
        ? row.nextElementSibling
        : null;
      preview?.querySelectorAll('input[name="remove_option_images[]"]').forEach(input => {
        input.value = String(idx);
      });
    });
    optCount = container.querySelectorAll('.option-row').length;
  };

  const attachRemove = row => {
    row.querySelector('.remove-opt-btn')?.addEventListener('click', () => {
      const preview = row.nextElementSibling?.classList.contains('option-media-preview')
        ? row.nextElementSibling
        : null;
      preview?.remove();
      row.remove();
      reindexOptions();
    });
  };

  container?.querySelectorAll('.option-row').forEach(attachRemove);
  reindexOptions();

  addOptBtn.addEventListener('click', () => {
    optCount++;
    const row = document.createElement('div');
    row.className = 'option-row flex gap-sm mt-sm';
    row.innerHTML = `
      <input class="form-control" type="text" name="options[]" placeholder="Option ${optCount}" required>
      <input type="hidden" name="existing_option_images[]" value="">
      <input class="form-control option-image-input" type="file" name="option_images[]" accept="image/jpeg,image/png,image/gif,image/webp">
      <label class="flex-center gap-sm" style="flex-shrink:0;font-size:.85rem;white-space:nowrap;">
        <input type="checkbox" name="correct_options[]" value="${optCount - 1}"> Correct
      </label>
      <button type="button" class="btn btn--outline btn--sm remove-opt-btn">✕</button>
    `;
    container.appendChild(row);
    attachRemove(row);
    reindexOptions();
  });
});

// ── Question type toggle (admin) ─────────────────────────────
document.querySelectorAll('select[name="type"]').forEach(qTypeSelect => {
  const form = qTypeSelect.closest('form') || document;
  const toggleSections = () => {
    const type = qTypeSelect.value;
    const optionsSection = form.querySelector('[data-options-section], #options-section');
    const numericalSection = form.querySelector('[data-numerical-section], #numerical-section');
    optionsSection?.classList.toggle('hidden', type === 'numerical');
    numericalSection?.classList.toggle('hidden', type !== 'numerical');

    optionsSection?.querySelectorAll('input, select, textarea').forEach(el => {
      if (type === 'numerical') {
        if (el.hasAttribute('required')) el.dataset.wasRequired = '1';
        el.required = false;
        el.disabled = true;
      } else {
        el.disabled = false;
        el.required = false;
      }
    });
    numericalSection?.querySelectorAll('input, select, textarea').forEach(el => {
      if (type !== 'numerical') {
        if (el.hasAttribute('required')) el.dataset.wasRequired = '1';
        el.required = false;
        el.disabled = true;
      } else {
        el.disabled = false;
        el.required = false;
      }
    });
  };
  qTypeSelect.addEventListener('change', toggleSections);
  toggleSections();
});
