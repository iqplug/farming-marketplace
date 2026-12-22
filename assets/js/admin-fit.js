// v15.9: big figures in admin cards shrink to fit their card (CSS reads --n, the number of characters)
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.stats-grid .stat-value, .card-grid .stat, .stat-card .value, .stat-card .stat-val').forEach(function (e) {
    e.style.setProperty('--n', Math.max(4, e.textContent.trim().length));
  });
});
