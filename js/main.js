// Мобильное меню
const menuToggle = document.querySelector('.menu-toggle');
const nav = document.querySelector('.nav');

function setMenu(open) {
  nav.classList.toggle('open', open);
  menuToggle.setAttribute('aria-expanded', String(open));
}

menuToggle.addEventListener('click', function () {
  setMenu(!nav.classList.contains('open'));
});

// После выбора пункта меню закрываем его
nav.addEventListener('click', function (e) {
  if (e.target.closest('a')) setMenu(false);
});


// Текущий год в подвале, чтобы он не устаревал
document.getElementById('year').textContent = new Date().getFullYear();
