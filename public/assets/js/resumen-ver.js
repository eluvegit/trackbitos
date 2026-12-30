{
const $ = i => document.getElementById(i);
const s = $('s'), pantallas = [...s.querySelectorAll('section')], barra = [...$('p').children];
const calma = matchMedia('(prefers-reduced-motion: reduce)').matches;
const actual = () => Math.round(s.scrollLeft / s.clientWidth);
const ir = i => s.scrollTo({ left: Math.max(0, Math.min(pantallas.length - 1, i)) * s.clientWidth, behavior: calma ? 'auto' : 'smooth' });
const pintar = () => {
    const c = actual(), color = /\b[rk]\b/.test(pantallas[c].className) ? '#fff' : '#1b1a1d';
    barra.forEach((e, i) => e.classList.toggle('on', i <= c));
    $('p').style.color = $('x').style.color = color;
    $('a').hidden = c === 0;
    $('b').textContent = c === pantallas.length - 1 ? 'Verlo otra vez' : 'Siguiente';
};
s.addEventListener('scroll', pintar, { passive: true });
$('a').onclick = () => ir(actual() - 1);
$('b').onclick = () => ir(actual() === pantallas.length - 1 ? 0 : actual() + 1);
addEventListener('keydown', e => {
    if (e.key === 'Escape') location.href = $('x').href;
    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
    e.preventDefault();
    ir(actual() + (e.key === 'ArrowRight' ? 1 : -1));
});
let donde = 0;
s.addEventListener('scrollend', () => { donde = actual(); });
addEventListener('resize', () => s.scrollTo({ left: donde * s.clientWidth, behavior: 'instant' }));
pintar();

if (RESUMEN.cerrado) {
    const antes = (document.cookie.match(/(?:^|; )tb_resumen_visto=([^;]*)/) || [])[1] || '';
    const vistos = antes.split(',').filter(x => x && x !== RESUMEN.clave).slice(-5);
    document.cookie = 'tb_resumen_visto=' + [...vistos, RESUMEN.clave].join(',') + '; path=/; max-age=31536000; samesite=lax';
}

document.querySelectorAll('.guardar').forEach(b => b.onclick = async () => {
    await document.fonts.ready;
    const c = document.createElement('canvas'), x = c.getContext('2d'), fuente = '"Familjen Grotesk", system-ui, sans-serif';
    c.width = 1080; c.height = 1350;
    x.fillStyle = '#e5401c'; x.fillRect(0, 0, 1080, 1350);
    x.fillStyle = '#fff'; x.font = '700 84px ' + fuente; x.fillText(b.dataset.titulo, 80, 160, 920);
    JSON.parse(b.dataset.cifras).forEach(([n, texto], i) => {
        const px = 80 + (i % 2) * 480, py = 370 + Math.floor(i / 2) * 250;
        x.fillStyle = '#ffd21f'; x.font = '700 130px ' + fuente; x.fillText(n, px, py, 440);
        x.fillStyle = '#fff'; x.font = '500 36px ' + fuente; x.fillText(texto, px, py + 54, 440);
    });
    c.toBlob(f => {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(f);
        a.download = 'trackbitos-' + RESUMEN.clave + '.png';
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    });
});
}
