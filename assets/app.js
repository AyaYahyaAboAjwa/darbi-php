'use strict';

/* Light and dark theme */
const root = document.documentElement;
function showTheme(theme) {
  root.dataset.theme = theme;
  document.querySelector('meta[name="theme-color"]').content = theme === 'dark' ? '#15191b' : '#fafaf7';
  document.querySelector('[data-theme-toggle]').setAttribute('aria-label', `Switch to ${theme === 'dark' ? 'light' : 'dark'} theme`);
}
showTheme(root.dataset.theme);
document.querySelector('[data-theme-toggle]').addEventListener('click', () => {
  const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
  showTheme(theme);
  try { localStorage.setItem('darbi-theme', theme); } catch { /* Storage can be blocked. */ }
});

/* Forms with data-confirm ask before they are sent. */
for (const form of document.querySelectorAll('form[data-confirm]')) {
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const dialog = document.createElement('dialog');
    const text = document.createElement('p');
    text.textContent = form.dataset.confirm;
    const buttons = document.createElement('form');
    buttons.method = 'dialog';
    buttons.className = 'buttons';
    for (const [value, label, kind] of [['no', 'Cancel', 'btn-outline'], ['yes', 'Yes, continue', 'btn-primary']]) {
      const button = document.createElement('button');
      button.value = value;
      button.className = `btn ${kind}`;
      button.textContent = label;
      buttons.append(button);
    }
    dialog.className = 'card';
    dialog.append(text, buttons);
    dialog.addEventListener('close', () => {
      dialog.remove();
      if (dialog.returnValue === 'yes') form.submit();
    });
    document.body.append(dialog);
    dialog.showModal();
  });
}

/* A form is sent only once, however many times the button is pressed. */
document.addEventListener('submit', (event) => {
  if (event.defaultPrevented || event.target.method === 'dialog') return;
  // After the form's values are collected, because a disabled button would lose its own value.
  setTimeout(() => { for (const button of event.target.querySelectorAll('button')) button.disabled = true; });
});
// The browser's back button can bring a page back with its buttons still disabled.
addEventListener('pageshow', (event) => {
  if (event.persisted) for (const button of document.querySelectorAll('button:disabled')) button.disabled = false;
});

/* The current password is asked for only when the email changes. Without JavaScript it is always shown. */
for (const box of document.querySelectorAll('[data-show-when-changed]')) {
  const input = document.getElementById(box.dataset.showWhenChanged);
  const update = () => { box.hidden = input.value.trim().toLowerCase() === input.defaultValue.toLowerCase() && !box.querySelector('.error'); };
  // After an error the field already holds the changed email, so it stays visible.
  if (!document.querySelector('.error')) update();
  input.addEventListener('input', update);
}

/* data-show-when="field-id=value" shows a part of a form only for that choice. */
for (const box of document.querySelectorAll('[data-show-when]')) {
  const [id, value] = box.dataset.showWhen.split('=');
  const input = document.getElementById(id);
  const update = () => { box.hidden = input.value !== value; };
  update();
  input.addEventListener('change', update);
}

/* A video that can't be loaded says so. */
document.querySelector('[data-video]')?.addEventListener('error', () => {
  document.querySelector('[data-video-error]').hidden = false;
});

/* The order of questions in a quiz is the order of the list. */
document.querySelector('[data-sortable]')?.addEventListener('click', (event) => {
  const button = event.target.closest('[data-move]');
  if (!button) return;
  const item = button.closest('li');
  const other = button.dataset.move === 'up' ? item.previousElementSibling : item.nextElementSibling;
  if (!other) return;
  button.dataset.move === 'up' ? other.before(item) : other.after(item);
  button.focus();
});

/* Taking a quiz: answers are saved as they are chosen, and a lost connection never loses them. */
const quiz = document.querySelector('[data-quiz]');
if (quiz) {
  const status = quiz.querySelector('[data-quiz-status]');
  const submit = quiz.querySelector('.submit-row button');
  let latest = 0;
  let submitting = false;

  // Returns whether the server has the answers. "late" and "closed" also count: the server decides the rest.
  const save = async () => {
    const body = new FormData(quiz);
    body.append('action', 'save');
    try {
      const response = await fetch(quiz.action, { method: 'POST', body, signal: AbortSignal.timeout(15000) });
      if (!response.ok || response.redirected) return response.redirected ? 'login' : 'failed';
      await response.json();
      return 'saved';
    } catch {
      return 'failed';
    }
  };
  const problem = (state) => (state === 'login'
    ? "You're logged out. Log in from another tab, then come back and press Submit again."
    : "Your answers aren't saved yet: there is no connection. Keep this page open and try again.");

  quiz.addEventListener('change', async (event) => {
    event.target.closest('.question').classList.remove('missing');
    const mine = ++latest;
    status.textContent = 'Saving…';
    const state = await save();
    if (mine === latest && !submitting) status.textContent = state === 'saved' ? 'Your answers are saved' : problem(state);
  });
  addEventListener('online', async () => {
    if (!submitting && await save() === 'saved') status.textContent = 'Your answers are saved';
  });

  const send = async () => {
    if (submitting) return;
    submitting = true;
    submit.disabled = true;
    status.textContent = 'Submitting…';
    const state = await save();
    if (state === 'saved') {
      quiz.submit();
      return;
    }
    submitting = false;
    submit.disabled = false;
    status.textContent = problem(state);
  };
  quiz.addEventListener('submit', (event) => {
    event.preventDefault();
    const missing = [...quiz.querySelectorAll('.question')].filter((question) => !question.querySelector(':checked'));
    for (const question of missing) question.classList.add('missing');
    if (missing.length) {
      status.textContent = missing.length === 1 ? '1 question has no answer yet' : `${missing.length} questions have no answer yet`;
      missing[0].scrollIntoView({ block: 'center' });
      missing[0].querySelector('input').focus({ preventScroll: true });
      return;
    }
    send();
  });

  if (quiz.dataset.seconds) {
    const end = Date.now() + quiz.dataset.seconds * 1000;
    const timer = quiz.querySelector('[data-timer]');
    let lastTry = 0;
    const tick = () => {
      const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
      timer.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
      timer.parentElement.classList.toggle('ending', left <= 60);
      // When the time ends, what is answered is submitted; without a connection it tries again.
      if (!left && Date.now() - lastTry > 5000) {
        lastTry = Date.now();
        send();
      }
    };
    tick();
    setInterval(tick, 500);
  }
}
