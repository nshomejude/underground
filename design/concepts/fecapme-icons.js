/* FECAPME icon set: 24x24, outline, 1.75 stroke. Injected as an SVG sprite; use <svg class="ic"><use href="#i-globe"/></svg>. */
(function(){
  var s={
    globe:'<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c-2.600 2.400-4 5.500-4 9s1.400 6.600 4 9c2.600-2.400 4-5.500 4-9s-1.400-6.600-4-9z"/><path d="M4.500 7.500h15M4.500 16.500h15"/>',
    trade:'<path d="M5 8h13"/><path d="M15 5l3 3-3 3"/><path d="M19 16H6"/><path d="M9 13l-3 3 3 3"/>',
    company:'<rect x="5" y="3" width="14" height="18" rx="1.500"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2"/><path d="M10 21v-3h4v3"/>',
    growth:'<path d="M3 20h18"/><path d="M5 16l4-4 3 3 6-7"/><path d="M14.500 8H18v3.500"/>',
    network:'<circle cx="12" cy="5.500" r="2.300"/><circle cx="5.500" cy="18" r="2.300"/><circle cx="18.500" cy="18" r="2.300"/><path d="M10.900 7.600L6.600 15.900M13.100 7.600l4.300 8.300M7.900 18h8.200"/>',
    collab:'<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.500"/><path d="M3 20c0-3.500 2.700-6 6-6s6 2.500 6 6"/><path d="M15.500 14.200c3 0 5.500 1.700 5.500 4.800"/>',
    petition:'<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9 12h6M9 15.500h3"/><path d="M12.500 19.500l5-5 1.500 1.500-5 5-2 .5z" stroke-width="1.500"/>',
    doc:'<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9 12h6M9 16h6"/>',
    shield:'<path d="M12 3l8 3v6c0 5-3.400 8-8 9-4.600-1-8-4-8-9V6z"/><path d="M8.500 12l2.500 2.500 4.500-5"/>',
    user:'<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.600-7 8-7s8 3 8 7"/>',
    search:'<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
    calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    grad:'<path d="M12 4L2 9l10 5 10-5z"/><path d="M6 11.500V16c3 2 9 2 12 0v-4.500"/>',
    pin:'<path d="M12 21s-7-5.500-7-11a7 7 0 0114 0c0 5.500-7 11-7 11z"/><circle cx="12" cy="10" r="2.500"/>',
    coins:'<path d="M4 7c0-1.700 3.600-3 8-3s8 1.300 8 3-3.600 3-8 3-8-1.300-8-3z"/><path d="M4 7v5c0 1.700 3.600 3 8 3s8-1.300 8-3V7"/><path d="M4 12v5c0 1.700 3.600 3 8 3s8-1.300 8-3v-5"/>',
    mega:'<path d="M4 10v4h3l8 4V6L7 10z"/><path d="M18 9.500a4 4 0 010 5"/>',
    chat:'<path d="M4 5h16v11H9l-5 4z"/>',
    lock:'<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
    download:'<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
    arrow:'<path d="M5 12h14M13 6l6 6-6 6"/>',
    check:'<path d="M5 12.500l4.500 4.500L19 7"/>',
    chev:'<path d="M6 9l6 6 6-6"/>',
    plus:'<path d="M12 5v14M5 12h14"/>',
    mail:'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    phone:'<path d="M5 4h4l2 5-2.500 1.500a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>',
    badge:'<circle cx="12" cy="9" r="5"/><path d="M8.500 13.500L7 21l5-3 5 3-1.500-7.500"/>',
    chart:'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    play:'<circle cx="12" cy="12" r="9"/><path d="M10 8.500l6 3.500-6 3.500z"/>',
    image:'<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.800"/><path d="M21 16l-5-5-9 8"/>',
    mic:'<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0014 0M12 18v3"/>',
    up:'<path d="M12 19V5M6 11l6-6 6 6"/>',
    infog:'<path d="M4 20V4"/><path d="M8 16V12M12 16V8M16 16v-3M20 16V6"/>'
  };
  var h='<svg xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true"><defs>';
  for(var k in s){h+='<symbol id="i-'+k+'" viewBox="0 0 24 24">'+s[k]+'</symbol>';}
  h+='<symbol id="i-star" viewBox="0 0 24 24"><path d="M12 2l2.900 6.900 7.100.6-5.400 4.700 1.700 7.300L12 17.800 5.700 21.500l1.700-7.300L2 9.500l7.100-.6z" fill="currentColor" stroke="none"/></symbol></defs></svg>';
  function inject(){document.body.insertAdjacentHTML('afterbegin',h)}
  if(document.body)inject();else document.addEventListener('DOMContentLoaded',inject);
  window.FECAPME_ICONS=Object.keys(s);
})();
