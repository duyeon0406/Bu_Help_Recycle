// 브라우저 알림: 읽지 않은 알림이 있으면 한 번만 데스크톱 알림으로 표시
(function () {
  const main = document.querySelector('main');
  const id = main && main.dataset.noticeId;
  if (!id || !('Notification' in window) || Notification.permission !== 'granted') return;
  let last = null;
  try { last = localStorage.getItem('lastNotice'); } catch (e) {}
  if (last === id) return;
  new Notification('우리동네 분리배출', { body: main.dataset.noticeMsg });
  try { localStorage.setItem('lastNotice', id); } catch (e) {}
})();

// 브라우저 알림 권한 요청 버튼
document.querySelectorAll('[data-ask-notify]').forEach(btn => {
  if (!('Notification' in window)) { btn.textContent = '이 브라우저는 알림을 지원하지 않습니다'; btn.disabled = true; return; }
  const sync = () => { if (Notification.permission === 'granted') { btn.textContent = '브라우저 알림 켜짐 ✓'; btn.disabled = true; } };
  sync();
  btn.addEventListener('click', () => Notification.requestPermission().then(sync));
});

// 현재 위치 가져오기 (무단투기 신고)
document.querySelectorAll('[data-geo]').forEach(btn => {
  btn.addEventListener('click', () => {
    const out = document.getElementById('geo-status');
    if (!navigator.geolocation) { out.textContent = '위치 기능을 지원하지 않는 브라우저입니다.'; return; }
    out.textContent = '위치 확인 중...';
    navigator.geolocation.getCurrentPosition(p => {
      document.querySelector('[name=lat]').value = p.coords.latitude.toFixed(7);
      document.querySelector('[name=lng]').value = p.coords.longitude.toFixed(7);
      out.textContent = `좌표 입력됨 (${p.coords.latitude.toFixed(5)}, ${p.coords.longitude.toFixed(5)})`;
    }, () => { out.textContent = '위치를 가져오지 못했습니다. 주소만 입력해도 됩니다.'; }, { enableHighAccuracy: true, timeout: 10000 });
  });
});

// 대형폐기물 수수료 실시간 계산 (최종 금액은 서버에서 다시 계산)
(function () {
  const form = document.getElementById('bulky-form');
  if (!form) return;
  const total = document.getElementById('fee-total');
  const calc = () => {
    let sum = 0, cnt = 0;
    form.querySelectorAll('input.qty').forEach(i => {
      const q = Math.max(0, parseInt(i.value || '0', 10));
      const sub = q * parseInt(i.dataset.fee, 10);
      i.closest('tr').querySelector('.sub').textContent = sub ? sub.toLocaleString() + '원' : '-';
      sum += sub; cnt += q;
    });
    total.textContent = sum.toLocaleString() + '원';
    form.querySelector('button[type=submit]').disabled = cnt === 0;
  };
  form.addEventListener('input', calc);
  calc();
  // 더블클릭 방지
  form.addEventListener('submit', () => { form.querySelector('button[type=submit]').disabled = true; });
})();

// 삭제 등 확인
document.addEventListener('submit', e => {
  const msg = e.target.dataset.confirm;
  if (msg && !confirm(msg)) e.preventDefault();
});
