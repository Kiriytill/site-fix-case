// Форма записи: маска телефона, проверка полей и отправка на send.php без перезагрузки
(function () {
  const form = document.getElementById('leadForm');
  const success = document.getElementById('success');
  const button = form.querySelector('.btn');
  const formError = form.querySelector('.form__error');
  const phone = form.elements.phone;
  // Демо-режим включается только в сборке для GitHub Pages: там нет PHP, заявка никуда не отправляется
  const demo = 'demo' in document.documentElement.dataset;

  function stamp() {
    form.elements.started.value = String(Date.now());
    form.elements.page.value = location.href;
  }
  stamp();

  // Маска телефона: +7 (999) 123-45-67
  let prefixSkipped = false;
  phone.addEventListener('input', function () {
    const raw = phone.value;
    let d = raw.replace(/\D/g, '');
    if (raw.trimStart().startsWith('+7')) d = d.slice(1);
    else if (d.length === 11 && /^[78]/.test(d)) d = d.slice(1);
    // Первую «8» или «7», набранную по привычке, один раз считаем кодом страны
    if ((d === '8' || d === '7') && !prefixSkipped) { d = ''; prefixSkipped = true; }
    else if (d === '') prefixSkipped = false;
    if (d.length > 10 && /^[78]/.test(d)) d = d.slice(1);
    d = d.slice(0, 10);
    let out = '+7';
    if (d.length) out += ' (' + d.slice(0, 3);
    if (d.length > 3) out += ') ' + d.slice(3, 6);
    if (d.length > 6) out += '-' + d.slice(6, 8);
    if (d.length > 8) out += '-' + d.slice(8, 10);
    phone.value = out;
  });
  phone.addEventListener('focus', function () { if (!phone.value) phone.value = '+7 '; });
  phone.addEventListener('blur', function () { if (phone.value.trim() === '+7') phone.value = ''; });

  const validators = {
    name: function (v) { return v.trim().length < 2 ? 'Введите имя (минимум 2 буквы)' : ''; },
    phone: function (v) { return v.replace(/\D/g, '').length !== 11 ? 'Введите телефон полностью' : ''; },
    consent: function () { return form.elements.consent.checked ? '' : 'Нужно согласие на обработку данных'; },
  };

  function showError(name, message) {
    const input = form.elements[name];
    if (!input) return;
    const field = input.closest('.field');
    field.classList.toggle('has-error', Boolean(message));
    field.querySelector('.field__error').textContent = message || '';
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
  }

  function validate(name) {
    const message = validators[name](form.elements[name].value);
    showError(name, message);
    return !message;
  }

  Object.keys(validators).forEach(function (name) {
    const input = form.elements[name];
    input.addEventListener(input.type === 'checkbox' ? 'change' : 'blur', function () { validate(name); });
    input.addEventListener('input', function () {
      if (input.closest('.field').classList.contains('has-error')) validate(name);
    });
  });

  function setLoading(on) {
    button.disabled = on;
    button.textContent = on ? 'Отправляем…' : 'Отправить';
  }

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    formError.textContent = '';
    const ok = Object.keys(validators).map(validate);
    if (ok.includes(false)) {
      const first = form.querySelector('.has-error input');
      if (first) first.focus();
      return;
    }

    setLoading(true);
    if (demo) {
      await new Promise(function (resolve) { setTimeout(resolve, 600); });
      setLoading(false);
      success.querySelector('p').textContent = 'Это демо-версия сайта: заявка никуда не отправлена. На хостинге с PHP она придёт в Telegram.';
      form.hidden = true;
      success.hidden = false;
      success.querySelector('button').focus();
      return;
    }
    const controller = new AbortController();
    const timer = setTimeout(function () { controller.abort(); }, 15000);
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { Accept: 'application/json' },
        signal: controller.signal,
      });
      const data = await response.json().catch(function () { return {}; });
      if (response.ok && data.ok) {
        form.hidden = true;
        success.hidden = false;
        success.querySelector('button').focus();
        return;
      }
      if (data.errors) Object.keys(data.errors).forEach(function (name) { showError(name, data.errors[name]); });
      formError.textContent = data.error || 'Не удалось отправить заявку. Позвоните нам: +7 (900) 555-21-21.';
    } catch (err) {
      formError.textContent = 'Нет связи с сервером. Проверьте интернет и попробуйте ещё раз.';
    } finally {
      clearTimeout(timer);
      setLoading(false);
    }
  });

  document.getElementById('again').addEventListener('click', function () {
    form.reset();
    stamp();
    success.hidden = true;
    form.hidden = false;
    form.elements.name.focus();
  });
})();
