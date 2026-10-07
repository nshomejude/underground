<style>
    .co-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
    .co-field { display: flex; flex-direction: column; gap: 6px; font-size: 13px; border: 0; padding: 0; margin: 0; }
    .co-field input, .co-field select, .co-field textarea { border: 1px solid var(--hairline, rgba(127,127,127,.35)); border-radius: 8px; padding: 8px 10px; background: transparent; color: inherit; font: inherit; }
    .co-wide { grid-column: 1 / -1; }
    .co-checks { display: flex; flex-wrap: wrap; gap: 8px 16px; }
    .co-err { color: #d9534f; }
    .co-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .co-table th, .co-table td { text-align: left; padding: 8px 6px; border-bottom: 1px solid var(--hairline, rgba(127,127,127,.2)); vertical-align: top; }
    .co-inline { display: inline; }
    .co-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 12px; }
    .co-muted { opacity: .7; font-size: 12px; }
    details.co-edit > summary { cursor: pointer; font-size: 12px; }
</style>
