/** Draws fireworks on a canvas until the returned function is called. */
export function startFireworks(canvas) {
    const ctx = canvas.getContext('2d');
    const resize = () => { canvas.width = innerWidth; canvas.height = innerHeight; };
    resize();
    addEventListener('resize', resize);
    let rockets = [];
    let sparks = [];
    let last = performance.now();
    let nextLaunch = 0;
    let frame;

    const draw = (now) => {
        const dt = Math.min(0.05, (now - last) / 1000);
        last = now;
        const unit = canvas.height / 1080;
        ctx.globalCompositeOperation = 'destination-out';
        ctx.fillStyle = `rgba(0,0,0,${1 - Math.exp(-dt * 7)})`;
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.globalCompositeOperation = 'lighter';

        if ((nextLaunch -= dt) <= 0) {
            nextLaunch = 0.2 + Math.random() * 0.5;
            rockets.push({ x: canvas.width * (0.12 + Math.random() * 0.76), y: canvas.height, vy: -(700 + Math.random() * 330) * unit, fuse: 1 + Math.random() * 0.4, hue: Math.random() * 360 });
        }
        rockets = rockets.filter((r) => {
            r.y += r.vy * dt;
            r.vy += 330 * unit * dt;
            ctx.fillStyle = '#ffe9b8';
            ctx.fillRect(r.x - 2 * unit, r.y, 4 * unit, 10 * unit);
            if ((r.fuse -= dt) > 0) return true;
            for (let i = 0; i < 130; i++) {
                const a = Math.random() * Math.PI * 2;
                const v = (260 + Math.random() * 260) * unit * (i % 4 ? 1 : 0.5);
                sparks.push({ x: r.x, y: r.y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, life: 1, fade: 0.4 + Math.random() * 0.35, hue: r.hue + Math.random() * 40 });
            }
            return false;
        });
        sparks = sparks.filter((s) => {
            const drag = Math.exp(-1.3 * dt);
            s.vx *= drag;
            s.vy = s.vy * drag + 170 * unit * dt;
            s.x += s.vx * dt;
            s.y += s.vy * dt;
            if ((s.life -= s.fade * dt) <= 0) return false;
            ctx.fillStyle = `hsla(${s.hue},100%,${55 + s.life * 25}%,${s.life})`;
            ctx.beginPath();
            ctx.arc(s.x, s.y, 3.2 * unit, 0, 7);
            ctx.fill();
            return true;
        });
        frame = requestAnimationFrame(draw);
    };
    frame = requestAnimationFrame(draw);
    return () => { cancelAnimationFrame(frame); removeEventListener('resize', resize); };
}
