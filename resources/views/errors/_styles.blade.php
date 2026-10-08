{{-- Inline brand styles for every error page. Deliberately not Vite/Tailwind: these must work
     even when the asset build, the database or the session is what failed.
     Palette: FECAPME primary green #003726, deep green #00231D, gold #CD911A / #EEB337, warm ivory #FBF8EE. --}}
<style>
    .er-page { margin: 0; background: #fbf8ee; color: #3b4741; font: 400 17px/1.65 'Source Sans 3', 'Segoe UI', system-ui, -apple-system, sans-serif; -webkit-font-smoothing: antialiased; }
    .er-page *, .er *, .er *::before, .er *::after { box-sizing: border-box; }
    .er { position: relative; display: flex; align-items: center; justify-content: center; overflow: hidden; min-height: 70vh; padding: 64px 16px; background: #fbf8ee radial-gradient(900px 480px at 50% -10%, rgba(205, 145, 26, 0.14), transparent 62%); color: #3b4741; font-family: 'Source Sans 3', 'Segoe UI', system-ui, sans-serif; }
    .er::after { content: ''; position: absolute; inset: auto 0 0 0; height: 6px; background: linear-gradient(90deg, #003726 0 33%, #cd911a 33% 66%, #003726 66%); }
    .er-page .er { min-height: 100vh; min-height: 100dvh; }
    .er-code { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); margin: 0; font: 700 clamp(180px, 42vw, 420px)/1 'Source Serif 4', Georgia, 'Times New Roman', serif; color: #003726; opacity: 0.05; letter-spacing: -0.02em; pointer-events: none; user-select: none; white-space: nowrap; }
    .er-panel { position: relative; z-index: 1; display: flex; flex-direction: column; align-items: center; gap: 16px; width: 100%; max-width: 600px; padding: 40px 32px 36px; border: 1px solid #e6dfc9; border-top: 4px solid #cd911a; border-radius: 12px; background: #fff; box-shadow: 0 24px 60px -30px rgba(0, 35, 29, 0.35); text-align: center; }
    .er-seal { display: block; width: 96px; height: 96px; }
    .er-eyebrow { margin: 0; font-size: 13px; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; color: #9a6b0f; }
    .er-title { margin: 0; font: 700 clamp(28px, 6vw, 40px)/1.15 'Source Serif 4', Georgia, 'Times New Roman', serif; color: #003726; overflow-wrap: anywhere; }
    .er-rule { width: 64px; height: 3px; border: 0; margin: 0; background: #cd911a; }
    .er-text { margin: 0; max-width: 46ch; font-size: 17px; line-height: 1.65; color: #3b4741; }
    .er-hint { margin: 0; max-width: 46ch; font-size: 15px; line-height: 1.6; color: #5e6b63; }
    .er-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 8px; width: 100%; }
    .er-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; min-width: 48px; padding: 12px 24px; border: 1px solid #003726; border-radius: 8px; background: transparent; color: #003726; font: 700 15px/1.25 'Source Sans 3', 'Segoe UI', system-ui, sans-serif; text-decoration: none; cursor: pointer; transition: background 0.2s, color 0.2s; }
    .er-btn:hover { background: #eef3ef; }
    .er-btn-solid { background: #003726; color: #fff; box-shadow: inset 0 -2px 0 #cd911a; }
    .er-btn-solid:hover { background: #00231d; }
    .er-btn:focus-visible { outline: 3px solid #eeb337; outline-offset: 3px; }
    .er-ref { margin: 4px 0 0; padding: 10px 16px; border: 1px dashed #d6d5c3; border-radius: 8px; background: #fbf8ee; font-size: 14px; color: #5e6b63; }
    .er-ref code { margin-left: 6px; font: 700 15px/1 ui-monospace, 'SFMono-Regular', Consolas, monospace; letter-spacing: 0.12em; color: #003726; user-select: all; }
    .er-org { margin: 6px 0 0; font-size: 12px; letter-spacing: 0.06em; color: #87968f; }
    @media (max-width: 420px) { .er-panel { padding: 32px 20px 28px; } .er-actions .er-btn { width: 100%; } }
    @media (prefers-reduced-motion: reduce) { .er-btn { transition: none; } }
</style>
