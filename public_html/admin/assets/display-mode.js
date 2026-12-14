(function(){
  function start(){
    if(document.getElementById('ba-display-mode'))return;
    const button=document.createElement('button');button.id='ba-display-mode';button.type='button';button.className='ba-display-mode';
    function update(){const dark=document.documentElement.dataset.theme==='dark';button.innerHTML=dark?'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>':'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/></svg>';button.setAttribute('aria-label',dark?'Switch to light mode':'Switch to dark mode');button.setAttribute('aria-pressed',String(dark));}
    button.addEventListener('click',()=>{const theme=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=theme;try{localStorage.setItem('ba-theme',theme);localStorage.setItem('ba-theme-v','2');document.cookie='ba-theme='+theme+'; Path=/; Max-Age=31536000; SameSite=Lax'+(location.hostname==='battleasia.gg'||location.hostname.endsWith('.battleasia.gg')?'; Domain=.battleasia.gg':'')}catch(e){}const meta=document.querySelector('meta[name="theme-color"]');if(meta)meta.setAttribute('content',theme==='dark'?'#0e0f14':'#f7f8fb');update()});
    new MutationObserver(update).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});update();document.body.append(button);
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();
