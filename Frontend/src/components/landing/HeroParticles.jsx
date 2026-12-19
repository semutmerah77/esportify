import { useEffect, useRef } from "react";

const DESKTOP_COUNT = 60;
const MOBILE_COUNT = 28;
const MOBILE_MAX_WIDTH = 768;
const LINK_DISTANCE = 130;
const LINK_DISTANCE_MOBILE = 100;
const MOUSE_RADIUS = 120;

// Latar partikel biru untuk hero. Posisinya mengikuti elemen induk (.ld-hero),
// jadi induknya harus position: relative.
function HeroParticles() {
  const canvasRef = useRef(null);

  useEffect(() => {
    const canvas = canvasRef.current;
    const host = canvas?.parentElement;
    const ctx = canvas?.getContext("2d");
    if (!canvas || !host || !ctx) return undefined;

    const motionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");
    let reduced = motionQuery.matches;

    let width = 0;
    let height = 0;
    let particles = [];
    let frameId = 0;
    let running = false;
    let inView = true;
    let lastTime = 0;
    const mouse = { x: -9999, y: -9999 };

    const isSmall = () => width < MOBILE_MAX_WIDTH;

    const createParticle = () => {
      const angle = Math.random() * Math.PI * 2;
      const speed = 0.12 + Math.random() * 0.2; // pelan
      const baseVx = Math.cos(angle) * speed;
      const baseVy = Math.sin(angle) * speed;
      return {
        x: Math.random() * width,
        y: Math.random() * height,
        baseVx,
        baseVy,
        vx: baseVx,
        vy: baseVy,
        r: 1 + Math.random() * 1.4,
      };
    };

    const draw = () => {
      ctx.clearRect(0, 0, width, height);

      // Garis tipis antar partikel yang berdekatan
      const link = isSmall() ? LINK_DISTANCE_MOBILE : LINK_DISTANCE;
      ctx.lineWidth = 1;
      for (let i = 0; i < particles.length; i += 1) {
        const a = particles[i];
        for (let j = i + 1; j < particles.length; j += 1) {
          const b = particles[j];
          const dx = a.x - b.x;
          const dy = a.y - b.y;
          const d2 = dx * dx + dy * dy;
          if (d2 < link * link) {
            const alpha = (1 - Math.sqrt(d2) / link) * 0.35;
            ctx.strokeStyle = `rgba(96, 165, 250, ${alpha.toFixed(3)})`;
            ctx.beginPath();
            ctx.moveTo(a.x, a.y);
            ctx.lineTo(b.x, b.y);
            ctx.stroke();
          }
        }
      }

      ctx.fillStyle = "rgba(147, 197, 253, 0.85)";
      for (const p of particles) {
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
        ctx.fill();
      }
    };

    const update = (step) => {
      for (const p of particles) {
        // Menjauh sedikit dari kursor
        const dx = p.x - mouse.x;
        const dy = p.y - mouse.y;
        const d2 = dx * dx + dy * dy;
        if (d2 < MOUSE_RADIUS * MOUSE_RADIUS && d2 > 0.01) {
          const d = Math.sqrt(d2);
          const push = ((MOUSE_RADIUS - d) / MOUSE_RADIUS) * 0.6;
          p.vx += (dx / d) * push * step;
          p.vy += (dy / d) * push * step;
        }

        // Kecepatan kembali pelan ke kecepatan dasar
        p.vx += (p.baseVx - p.vx) * 0.03 * step;
        p.vy += (p.baseVy - p.vy) * 0.03 * step;

        p.x += p.vx * step;
        p.y += p.vy * step;

        // Keluar dari satu sisi, masuk dari sisi seberang
        if (p.x < -10) p.x = width + 10;
        else if (p.x > width + 10) p.x = -10;
        if (p.y < -10) p.y = height + 10;
        else if (p.y > height + 10) p.y = -10;
      }
    };

    const loop = (time) => {
      if (!running) return;
      const step = lastTime ? Math.min((time - lastTime) / 16.667, 3) : 1;
      lastTime = time;
      update(step);
      draw();
      frameId = requestAnimationFrame(loop);
    };

    const start = () => {
      if (running || reduced || !inView || document.hidden) return;
      running = true;
      lastTime = 0;
      frameId = requestAnimationFrame(loop);
    };

    const stop = () => {
      running = false;
      cancelAnimationFrame(frameId);
    };

    const resize = () => {
      const rect = host.getBoundingClientRect();
      if (!rect.width || !rect.height) return;
      width = rect.width;
      height = rect.height;

      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      canvas.width = Math.round(width * dpr);
      canvas.height = Math.round(height * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

      // Layar kecil: partikel dikurangi
      const target = isSmall() ? MOBILE_COUNT : DESKTOP_COUNT;
      if (particles.length > target) particles = particles.slice(0, target);
      while (particles.length < target) particles.push(createParticle());
      for (const p of particles) {
        p.x = Math.min(p.x, width);
        p.y = Math.min(p.y, height);
      }

      draw(); // satu frame diam, dipakai juga saat reduced motion
    };

    const onMouseMove = (e) => {
      const rect = host.getBoundingClientRect();
      mouse.x = e.clientX - rect.left;
      mouse.y = e.clientY - rect.top;
    };
    const onMouseLeave = () => {
      mouse.x = -9999;
      mouse.y = -9999;
    };
    const onVisibility = () => (document.hidden ? stop() : start());
    const onMotionChange = (e) => {
      reduced = e.matches;
      if (reduced) {
        stop();
        draw();
      } else {
        start();
      }
    };

    resize();
    start();

    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(host);

    let intersectionObserver = null;
    if (typeof IntersectionObserver !== "undefined") {
      intersectionObserver = new IntersectionObserver(([entry]) => {
        inView = entry.isIntersecting;
        if (inView) start();
        else stop();
      });
      intersectionObserver.observe(host);
    }

    host.addEventListener("mousemove", onMouseMove);
    host.addEventListener("mouseleave", onMouseLeave);
    document.addEventListener("visibilitychange", onVisibility);
    motionQuery.addEventListener?.("change", onMotionChange);

    return () => {
      stop();
      resizeObserver.disconnect();
      intersectionObserver?.disconnect();
      host.removeEventListener("mousemove", onMouseMove);
      host.removeEventListener("mouseleave", onMouseLeave);
      document.removeEventListener("visibilitychange", onVisibility);
      motionQuery.removeEventListener?.("change", onMotionChange);
    };
  }, []);

  return (
    <canvas ref={canvasRef} className="ld-hero-particles" aria-hidden="true" />
  );
}

export default HeroParticles;
