function toggleSidebar(){
  const sb = document.getElementById('sidebar');
  const ov = document.querySelector('.overlay');
  if(!sb || !ov) return;
  sb.classList.toggle('show');
  ov.classList.toggle('show');
}

document.querySelectorAll('.js-acc').forEach(btn => {
  btn.addEventListener('click', () => {
    btn.classList.toggle('nav-open');
    const arrow = btn.querySelector('.js-arrow');
    if (arrow) arrow.textContent = btn.classList.contains('nav-open') ? '▾' : '▸';
  });
});
