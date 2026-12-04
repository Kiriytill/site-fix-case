// Мобильное меню
document.querySelector('.burger').addEventListener('click', function () {
  document.querySelector('.nav').classList.toggle('open');
});

// Плавная прокрутка к блокам
$('a[href^="#"]').on('click', function (e) {
  e.preventDefault();
  $('html, body').animate({ scrollTop: $($(this).attr('href')).offset().top }, 600);
});
