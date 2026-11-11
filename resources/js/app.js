import './bootstrap';
const body = document.querySelector('#sms-body');
if (body) {
  const basic = new Set(Array.from('@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'));
  const extension = new Set(Array.from('\f^{}\\[~]|€'));
  body.addEventListener('input', () => {
    let units = 0, unicode = false;
    for (const c of body.value) {
      if (basic.has(c)) units++; else if (extension.has(c)) units += 2; else unicode = true;
    }
    if (unicode) units = body.value.length;
    const segments = units === 0 ? 0 : units <= (unicode ? 70 : 160) ? 1 : Math.ceil(units / (unicode ? 67 : 153));
    document.querySelector('#segment-estimate').textContent = `${Array.from(body.value).length} characters · ${unicode ? 'Unicode' : 'GSM-7'} · ~${segments} segments (estimate, not a billing guarantee)`;
  });
}
for (const form of document.querySelectorAll('form[data-confirm]')) form.addEventListener('submit', event => { if (!window.confirm(form.dataset.confirm)) event.preventDefault(); });
