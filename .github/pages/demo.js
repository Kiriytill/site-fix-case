// Плашка «учебный проект» и пометка у формы: подключаются только в сборке для GitHub Pages
(function () {
  const note = document.createElement('div');
  note.className = 'demo-note';
  note.setAttribute('role', 'note');
  note.innerHTML = '<span>Учебный проект: компания, адрес и телефон вымышленные</span><button type="button" aria-label="Скрыть">×</button>';
  note.querySelector('button').addEventListener('click', function () { note.remove(); });
  document.body.appendChild(note);

  const button = document.querySelector('#leadForm .btn');
  if (button) {
    const hint = document.createElement('p');
    hint.className = 'form-demo';
    hint.textContent = 'Демо-версия: заявки с этого адреса не отправляются.';
    button.insertAdjacentElement('afterend', hint);
  }
})();
