/* FECAPME network globe.
   World view: rotating orthographic globe, dotted land, trade arcs from Yaoundé.
   Cameroon view: the globe zooms onto Cameroon and connects all 10 regional capitals (illustrative outline). */
(function(){
  var cv=document.getElementById('globe'); if(!cv)return;
  var ctx=cv.getContext('2d'),dpr=Math.min(window.devicePixelRatio||1,2),W=0,H=0,R=0,cx=0,cy=0,Rcur=0;
  var reduce=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var D2R=Math.PI/180;
  var HOME={n:'Yaoundé',lat:3.848,lon:11.502};
  var CITIES=[
    {n:'Douala',lat:4.05,lon:9.70},{n:'Lagos',lat:6.52,lon:3.38},{n:'Abidjan',lat:5.36,lon:-4.02},
    {n:'Casablanca',lat:33.57,lon:-7.59},{n:'Cairo',lat:30.04,lon:31.24},{n:'Nairobi',lat:-1.29,lon:36.82},
    {n:'Johannesburg',lat:-26.20,lon:28.05},{n:'Paris',lat:48.86,lon:2.35},{n:'Brussels',lat:50.85,lon:4.35},
    {n:'Istanbul',lat:41.01,lon:28.98},{n:'Dubai',lat:25.20,lon:55.27},{n:'Beijing',lat:39.90,lon:116.40},
    {n:'Washington',lat:38.90,lon:-77.04},{n:'São Paulo',lat:-23.55,lon:-46.63}
  ];
  var ARCS=[1,4,5,7,8,10,11,12,13,6,2,3,9];
  /* The 10 regions of Cameroon, by regional capital. dx/dy/a = label offset and anchor. */
  var REGIONS=[
    {n:'Centre',c:'Yaoundé',lat:3.848,lon:11.502,hub:true,dx:12,dy:7,a:'left'},
    {n:'Littoral',c:'Douala',lat:4.051,lon:9.768,dx:0,dy:19,a:'center'},
    {n:'Ouest',c:'Bafoussam',lat:5.478,lon:10.418,dx:-10,dy:5,a:'right'},
    {n:'Nord-Ouest',c:'Bamenda',lat:5.959,lon:10.146,dx:-10,dy:-4,a:'right'},
    {n:'Sud-Ouest',c:'Buea',lat:4.153,lon:9.243,dx:-10,dy:4,a:'right'},
    {n:'Sud',c:'Ebolowa',lat:2.900,lon:11.150,dx:10,dy:6,a:'left'},
    {n:'Est',c:'Bertoua',lat:4.577,lon:13.684,dx:10,dy:4,a:'left'},
    {n:'Adamaoua',c:'Ngaoundéré',lat:7.327,lon:13.584,dx:10,dy:4,a:'left'},
    {n:'Nord',c:'Garoua',lat:9.301,lon:13.397,dx:10,dy:4,a:'left'},
    {n:'Extrême-Nord',c:'Maroua',lat:10.591,lon:14.316,dx:10,dy:4,a:'left'}
  ];
  /* neighbour links between regional capitals (indices into REGIONS) */
  var LINKS=[[9,8],[8,7],[7,6],[7,2],[2,3],[2,1],[1,4],[1,0],[5,0],[6,0]];
  var CM=[[9.83,2.33],[9.93,2.95],[9.55,3.75],[9.25,4.05],[8.90,4.40],[8.50,4.65],[8.85,5.60],[9.45,6.30],[9.80,6.80],[10.60,6.85],[11.25,6.45],[11.70,7.00],[12.15,7.70],[12.60,8.40],[12.90,9.20],[13.30,9.95],[13.70,10.80],[14.10,11.35],[14.65,12.10],[14.45,12.95],[14.00,13.05],[14.65,12.60],[15.05,11.85],[15.30,10.70],[15.10,9.95],[14.55,9.35],[14.20,8.70],[14.50,8.15],[15.20,7.55],[14.90,6.55],[15.30,5.90],[16.15,4.75],[16.20,3.55],[16.05,2.25],[14.50,2.20],[13.30,2.15],[11.35,2.30]];
  var CMLAT=7.6, CMLON=12.3, ZOOM=8.4, TILT0=18*D2R;
  var spin=-6*D2R, tilt=TILT0, kRaw=0, target=0, t0=performance.now(), visible=true, last=t0, raf=0, auto=true;

  function size(){
    var r=cv.getBoundingClientRect(); W=r.width; H=r.height;
    cv.width=Math.round(W*dpr); cv.height=Math.round(H*dpr); ctx.setTransform(dpr,0,0,dpr,0,0);
    cx=W/2; cy=H/2; R=Math.min(W,H)*0.46;
    ZOOM=(Math.min(W,H)*3.9)/R; /* fit Cameroon's height */
  }
  function lerp(a,b,t){return a+(b-a)*t}
  function ease(t){return t<.5?4*t*t*t:1-Math.pow(-2*t+2,3)/2}
  function angLerp(a,b,t){var d=((b-a+Math.PI)%(2*Math.PI)+2*Math.PI)%(2*Math.PI)-Math.PI;return a+d*t}
  function vec(lat,lon){var la=lat*D2R,lo=lon*D2R;return [Math.cos(la)*Math.sin(lo),Math.sin(la),Math.cos(la)*Math.cos(lo)];}
  function rot(v,yaw){
    var c=Math.cos(-yaw),s=Math.sin(-yaw);
    var x=v[0]*c+v[2]*s, z=-v[0]*s+v[2]*c, y=v[1];
    var ct=Math.cos(tilt),st=Math.sin(tilt);
    return [x,y*ct-z*st,y*st+z*ct];
  }
  function proj(v){return [cx+v[0]*Rcur, cy-v[1]*Rcur];}
  function slerp(a,b,t){
    var d=Math.max(-1,Math.min(1,a[0]*b[0]+a[1]*b[1]+a[2]*b[2])),om=Math.acos(d),so=Math.sin(om);
    if(so<1e-9)return a.slice();
    var f=Math.sin((1-t)*om)/so,g=Math.sin(t*om)/so;
    return [a[0]*f+b[0]*g,a[1]*f+b[1]*g,a[2]*f+b[2]*g];
  }
  function line(points,yaw,style,width){
    ctx.beginPath(); var pen=false;
    for(var i=0;i<points.length;i++){
      var p=rot(points[i],yaw);
      if(p[2]>0.02){var q=proj(p); if(!pen){ctx.moveTo(q[0],q[1]);pen=true}else ctx.lineTo(q[0],q[1]);} else pen=false;
    }
    ctx.strokeStyle=style; ctx.lineWidth=width; ctx.stroke();
  }
  /* great-circle arc lifted proportionally to its own length, so it looks right at any zoom */
  function arcPoints(a,b,N){
    var th=Math.acos(Math.max(-1,Math.min(1,a[0]*b[0]+a[1]*b[1]+a[2]*b[2])));
    var amp=0.16*th, pts=[];
    for(var s=0;s<=N;s++){var t=s/N,v=slerp(a,b,t),l=1+amp*Math.sin(Math.PI*t);pts.push([v[0]*l,v[1]*l,v[2]*l]);}
    return pts;
  }
  function strokeArc(pts,yaw,style,width){
    ctx.beginPath(); var pen=false;
    for(var i=0;i<pts.length;i++){var p=rot(pts[i],yaw); if(p[2]>0.0){var q=proj(p); if(!pen){ctx.moveTo(q[0],q[1]);pen=true}else ctx.lineTo(q[0],q[1]);} else pen=false;}
    ctx.strokeStyle=style; ctx.lineWidth=width; ctx.stroke();
  }
  function pulse(pts,yaw,ph,r,color){
    ph=((ph%1)+1)%1; var idx=Math.min(pts.length-1,Math.floor(ph*(pts.length-1))),p=rot(pts[idx],yaw);
    if(p[2]>0.02){var q=proj(p); ctx.beginPath(); ctx.arc(q[0],q[1],r,0,6.2832); ctx.fillStyle=color; ctx.fill();}
  }

  /* simplified continents -> dotted land mask (illustrative, not cartographic) */
  var POLY={
    africa:[[-17,21],[-16,28],[-10,35],[-2,36],[10,37],[11,33],[20,32],[32,31],[34,28],[38,20],[43,12],[51,12],[48,5],[41,-2],[40,-10],[40,-16],[35,-24],[32,-29],[27,-34],[19,-35],[15,-27],[12,-17],[13,-9],[9,-1],[9,4],[5,6],[-4,5],[-9,5],[-14,10],[-17,15]],
    eurasia:[[-9,37],[-9,43],[-2,43.5],[-1,46],[-4.5,48.5],[2,51],[5,53],[8,54],[9,57],[11,56],[12.5,54],[19,54.5],[21,57],[24,59],[30,60],[24,65],[21,64],[17,61],[18,59],[12,56],[11,59],[5,59],[5,62],[14,67],[20,70],[30,70],[41,67],[44,68],[60,69],[70,73],[82,73],[100,78],[113,74],[130,71],[140,72],[160,70],[170,69],[180,66],[180,62],[163,60],[156,51],[142,53],[141,47],[135,43],[130,42],[129,35],[126,35],[126,38],[122,40],[121,37],[119,35],[122,31],[121,28],[117,23],[110,21],[108,19],[106,17],[109,12],[105,9],[103,10],[100,13],[100,8],[103,1.5],[99,5],[98,10],[97,17],[94,17],[92,22],[89,22],[86,20],[80,15],[80,10],[77,8],[73,16],[72,21],[67,24],[62,25],[57,26],[56,27],[52,28],[50,30],[48,30],[48,29],[51,25],[52,24],[56,24],[58,21],[55,17],[44,12.5],[43,15],[39,21],[35,28],[34.5,31],[36,36],[30,36.5],[27,37],[26.5,40],[23,40],[24,38],[22,36.5],[20,40],[19,42],[14,45],[12.5,44],[18,40],[16,38],[15.5,40],[12,42],[9,44],[6,43],[3,43],[3,42],[0,39],[-1,37.5],[-5,36]],
    namerica:[[-168,66],[-160,71],[-141,70],[-125,70],[-95,72],[-82,69],[-80,63],[-94,59],[-90,52],[-79,52],[-78,62],[-65,60],[-56,52],[-60,47],[-66,44],[-70,43],[-74,40],[-76,35],[-81,31],[-80,25],[-83,29],[-90,30],[-97,27],[-97,22],[-92,18],[-87,21],[-88,16],[-83,10],[-80,8],[-84,10],[-87,13],[-92,15],[-105,20],[-110,24],[-112,29],[-115,30],[-110,23],[-117,32],[-121,35],[-124,41],[-124,48],[-130,55],[-140,60],[-152,59],[-165,55],[-158,58],[-165,62]],
    samerica:[[-80,8],[-72,12],[-62,10],[-52,5],[-50,0],[-44,-2],[-35,-6],[-39,-14],[-41,-22],[-48,-26],[-58,-35],[-57,-38],[-65,-41],[-67,-47],[-69,-52],[-72,-54],[-75,-48],[-73,-40],[-71,-30],[-70,-18],[-76,-14],[-81,-5],[-80,0],[-78,5]],
    australia:[[114,-22],[122,-18],[130,-12],[137,-12],[142,-11],[146,-19],[153,-26],[150,-37],[141,-38],[135,-34],[129,-32],[115,-34],[113,-26]]
  };
  function inside(x,y,poly){var c=false;for(var i=0,j=poly.length-1;i<poly.length;j=i++){var xi=poly[i][0],yi=poly[i][1],xj=poly[j][0],yj=poly[j][1];if(((yi>y)!==(yj>y))&&(x<(xj-xi)*(y-yi)/(yj-yi)+xi))c=!c;}return c;}
  var LAND=[];
  (function(){for(var la=-56;la<=76;la+=2.6){var step=2.6/Math.max(Math.cos(la*D2R),0.2);for(var lo=-180;lo<180;lo+=step){for(var k in POLY){if(inside(lo,la,POLY[k])){LAND.push(vec(la,lo));break;}}}}})();

  /* precompute geometry that does not depend on the view */
  var HV=vec(HOME.lat,HOME.lon), CMV=CM.map(function(p){return vec(p[1],p[0])});
  var RV=REGIONS.map(function(r){return vec(r.lat,r.lon)});
  var WORLD_ARCS=ARCS.map(function(ci){var c=CITIES[ci];return arcPoints(HV,vec(c.lat,c.lon),48);});
  var SPOKES=REGIONS.map(function(r,i){return i===0?null:arcPoints(HV,RV[i],40);});
  var LINK_ARCS=LINKS.map(function(l){return arcPoints(RV[l[0]],RV[l[1]],24);});
  var GRID_LAT=[],GRID_LON=[];
  (function(){var i,j,p;for(i=0;i<=16;i+=2){p=[];for(j=4;j<=22;j+=.5)p.push(vec(i,j));GRID_LAT.push(p);}for(i=6;i<=20;i+=2){p=[];for(j=-2;j<=18;j+=.5)p.push(vec(j,i));GRID_LON.push(p);}})();

  var legendA=document.getElementById('gl1'),legendB=document.getElementById('gl2'),btns=document.querySelectorAll('[data-view]');
  function setView(v,manual){
    target=(v==='cm')?1:0; if(manual)auto=false;
    for(var i=0;i<btns.length;i++)btns[i].setAttribute('aria-pressed',btns[i].getAttribute('data-view')===v?'true':'false');
    if(legendA){legendA.innerHTML=target?'<b>10 régions</b> reliées au siège de Yaoundé':'<b>Yaoundé</b> · siège de la fédération';}
    if(legendB){legendB.textContent=target?'Schéma illustratif':'Liaisons illustratives';}
    if(reduce){kRaw=target;frame(performance.now());}
  }
  for(var bi=0;bi<btns.length;bi++){btns[bi].addEventListener('click',function(e){setView(e.currentTarget.getAttribute('data-view'),true)});}

  function frame(now){
    if(!visible){cancelAnimationFrame(raf);raf=requestAnimationFrame(frame);return}
    var dt=Math.min((now-last)/1000,0.05); last=now;
    if(!reduce){
      if(kRaw<target)kRaw=Math.min(target,kRaw+dt/2.2); else if(kRaw>target)kRaw=Math.max(target,kRaw-dt/2.2);
    }
    var k=ease(kRaw);
    if(!reduce)spin+=(8*D2R)*dt*(1-k);
    var yaw=angLerp(spin,CMLON*D2R,k); tilt=lerp(TILT0,CMLAT*D2R,k); Rcur=R*Math.exp(k*Math.log(ZOOM));
    var tt=Math.max(0,(now-t0)/1000), i, j;
    ctx.clearRect(0,0,W,H);
    ctx.save();
    /* disc */
    ctx.beginPath(); ctx.arc(cx,cy,Rcur,0,6.2832); ctx.fillStyle='#0B3A2D'; ctx.fill();
    if(k<0.98){ctx.lineWidth=1.25; ctx.strokeStyle='rgba(216,178,90,'+(0.55*(1-k))+')'; ctx.stroke();}
    ctx.beginPath(); ctx.arc(cx,cy,Rcur,0,6.2832); ctx.clip();
    /* world graticule + land fade out as we zoom */
    if(k<0.98){
      var ga=(1-k);
      for(i=-60;i<=60;i+=30){var pts=[];for(j=-180;j<=180;j+=4)pts.push(vec(i,j));line(pts,yaw,'rgba(255,255,255,'+(0.16*ga)+')',1);}
      for(i=-180;i<180;i+=30){var pts2=[];for(j=-84;j<=84;j+=4)pts2.push(vec(j,i));line(pts2,yaw,'rgba(255,255,255,'+(0.16*ga)+')',1);}
      ctx.fillStyle='rgba(157,205,181,'+(0.55*ga)+')';
      for(i=0;i<LAND.length;i++){var lp=rot(LAND[i],yaw);if(lp[2]>0.06){var lq=proj(lp),lr=0.9+0.7*lp[2];ctx.fillRect(lq[0]-lr/2,lq[1]-lr/2,lr,lr);}}
    }
    /* local 2-degree grid fades in */
    if(k>0.2){var la2=(k-0.2)/0.8*0.22; for(i=0;i<GRID_LAT.length;i++)line(GRID_LAT[i],yaw,'rgba(255,255,255,'+la2+')',1); for(i=0;i<GRID_LON.length;i++)line(GRID_LON[i],yaw,'rgba(255,255,255,'+la2+')',1);}
    /* Cameroon outline */
    ctx.beginPath(); var pen=false;
    for(i=0;i<CMV.length;i++){var cp=rot(CMV[i],yaw);var cq=proj(cp);if(!pen){ctx.moveTo(cq[0],cq[1]);pen=true}else ctx.lineTo(cq[0],cq[1]);}
    ctx.closePath(); ctx.fillStyle='rgba(27,107,79,'+(0.30+0.55*k)+')'; ctx.fill();
    ctx.lineWidth=1+0.8*k; ctx.strokeStyle='rgba(216,178,90,'+(0.5+0.4*k)+')'; ctx.stroke();
    /* world arcs */
    if(k<0.98){
      WORLD_ARCS.forEach(function(arc,n){
        strokeArc(arc,yaw,'rgba(216,178,90,'+(0.42*(1-k))+')',1.25);
        pulse(arc,yaw,((tt*0.22)+n*0.37)%1,2.4,'rgba(244,223,166,'+(1-k)+')');
      });
      CITIES.forEach(function(c){var p=rot(vec(c.lat,c.lon),yaw); if(p[2]>0.05){var q=proj(p); ctx.beginPath(); ctx.arc(q[0],q[1],3,0,6.2832); ctx.fillStyle='rgba(216,178,90,'+(1-k)+')'; ctx.fill();}});
    }
    /* regional network */
    if(k>0.05){
      var ra=Math.min(1,k*1.6);
      LINK_ARCS.forEach(function(arc){strokeArc(arc,yaw,'rgba(216,178,90,'+(0.30*ra)+')',1);});
      SPOKES.forEach(function(arc,n){
        if(!arc)return;
        strokeArc(arc,yaw,'rgba(244,223,166,'+(0.75*ra)+')',1.5);
        pulse(arc,yaw,((tt*0.34)+n*0.21)%1,3,'rgba(255,255,255,'+ra+')');
      });
    }
    ctx.restore();
    /* nodes + labels */
    var nodeA=Math.min(1,k*2.2), fs=W<380?11:12.5;
    for(i=0;i<REGIONS.length;i++){
      var rg=REGIONS[i],pp=rot(RV[i],yaw); if(pp[2]<=0.05)continue; var pq=proj(pp);
      if(rg.hub){
        var pl=(tt%2.4)/2.4, hr=lerp(6,9,k);
        ctx.beginPath(); ctx.arc(pq[0],pq[1],hr+pl*(10+22*k),0,6.2832); ctx.strokeStyle='rgba(244,223,166,'+(0.55*(1-pl))+')'; ctx.lineWidth=1.5; ctx.stroke();
        ctx.beginPath(); ctx.arc(pq[0],pq[1],hr,0,6.2832); ctx.fillStyle='#fff'; ctx.fill();
        ctx.beginPath(); ctx.arc(pq[0],pq[1],hr*0.5,0,6.2832); ctx.fillStyle='#0F4D3A'; ctx.fill();
      }else if(k>0.05){
        var nr=lerp(2,5.5,k);
        ctx.beginPath(); ctx.arc(pq[0],pq[1],nr+2,0,6.2832); ctx.fillStyle='rgba(11,58,45,'+nodeA+')'; ctx.fill();
        ctx.beginPath(); ctx.arc(pq[0],pq[1],nr,0,6.2832); ctx.fillStyle='rgba(216,178,90,'+nodeA+')'; ctx.fill();
      }
      if(k>0.6){
        var la3=Math.min(1,(k-0.6)/0.4);
        ctx.font='600 '+fs+'px "Public Sans",system-ui,sans-serif'; ctx.textAlign=rg.a; ctx.textBaseline='middle';
        var lx=pq[0]+rg.dx*(fs/12.5), ly=pq[1]+rg.dy*(fs/12.5);
        ctx.lineJoin='round'; ctx.lineWidth=3.5; ctx.strokeStyle='rgba(11,58,45,'+(0.9*la3)+')'; ctx.strokeText(rg.n,lx,ly);
        ctx.fillStyle='rgba(255,255,255,'+la3+')'; ctx.fillText(rg.n,lx,ly);
      }
    }
    if(!reduce){cancelAnimationFrame(raf);raf=requestAnimationFrame(frame);}
  }
  size(); window.addEventListener('resize',function(){size();if(reduce)frame(performance.now())});
  if('IntersectionObserver' in window){new IntersectionObserver(function(e){visible=e[0].isIntersecting;if(visible){last=performance.now();}}).observe(cv);}
  if(reduce){spin=-8*D2R;}
  /* auto tour: world first, then zoom to Cameroon, unless the visitor takes control or the URL asks for a view */
  var q=(location.search.match(/[?&]view=(world|cm)/)||[])[1];
  if(q){setView(q,true);kRaw=target;}
  else if(!reduce){setTimeout(function(){if(auto)setView('cm',false)},5000);}
  frame(performance.now());
  window.addEventListener('load',function(){size();frame(performance.now())});
})();
