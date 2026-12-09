document.addEventListener('DOMContentLoaded',()=>{
  // Mobile navigation (sidebar)
  (function(){
    const layout=document.querySelector('.layout');
    const sidebar=document.getElementById('sidebar');
    const backdrop=document.getElementById('sidebarBackdrop');
    const toggles=[...document.querySelectorAll('#navToggle,#navToggleTop')];
    if(!layout||!sidebar||!toggles.length) return;
    function setOpen(open){
      layout.classList.toggle('nav-open',open);
      toggles.forEach(btn=>btn.setAttribute('aria-expanded',open?'true':'false'));
      if(backdrop){backdrop.hidden=!open;}
      document.body.style.overflow=open?'hidden':'';
    }
    toggles.forEach(btn=>btn.addEventListener('click',()=>setOpen(!layout.classList.contains('nav-open'))));
    if(backdrop) backdrop.addEventListener('click',()=>setOpen(false));
    sidebar.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>{
      if(window.matchMedia('(max-width:900px)').matches) setOpen(false);
    }));
    document.addEventListener('keydown',e=>{if(e.key==='Escape') setOpen(false);});
    window.addEventListener('resize',()=>{if(window.innerWidth>900) setOpen(false);});
  })();

  document.querySelectorAll('form').forEach(form=>{form.addEventListener('submit',()=>{const btn=form.querySelector('button[type="submit"],button:not([type])');if(btn&&!form.hasAttribute('onsubmit')){btn.dataset.old=btn.innerHTML;btn.disabled=true;btn.innerHTML='Memproses…';}})});
});

/* ===== Barcode scanner (scanner USB/Bluetooth + kamera) ===== */
(function(){
  const norm=v=>String(v||'').trim().toLowerCase();
  const statusEl=()=>document.getElementById('scanStatus');
  function say(msg,type){const el=statusEl();if(!el)return;el.textContent=msg;el.className='scan-status '+(type||'');}
  function beep(ok){try{const c=new (window.AudioContext||window.webkitAudioContext)(),o=c.createOscillator(),g=c.createGain();o.connect(g);g.connect(c.destination);o.frequency.value=ok?880:220;g.gain.value=.05;o.start();setTimeout(()=>{o.stop();c.close();},ok?90:250);}catch(e){}}

  // Pilih barang di form pengajuan
  function handleSelect(input,code){
    const sel=document.querySelector(input.dataset.target);if(!sel)return;
    const c=norm(code);
    const opt=[...sel.options].find(o=>norm(o.dataset.barcode)===c||norm(o.dataset.kode)===c||norm(o.dataset.units).split(/\s+/).includes(c));
    if(opt){sel.value=opt.value;sel.dispatchEvent(new Event('change'));say('✔ Dipilih: '+opt.textContent.trim(),'ok');beep(true);
      const jml=document.querySelector('input[name="jumlah"]');if(jml){jml.focus();jml.select();}}
    else{say('✖ Barcode "'+code+'" tidak ditemukan / barang tidak bisa dipinjam.','err');beep(false);input.select();return;}
    input.value='';
  }

  // Filter transaksi di halaman kelola peminjaman
  function handleFilter(input,code){
    const c=norm(code);
    const rows=[...document.querySelectorAll('tbody tr[data-codes]')];
    let found=0,aktif=null;
    rows.forEach(r=>{
      const hit=r.dataset.codes.split(/\s+/).includes(c);
      r.style.display=hit?'':'none';r.classList.toggle('scan-hit',hit);
      if(hit){found++;if(!aktif&&r.dataset.status==='disetujui')aktif=r;}
    });
    if(!found){rows.forEach(r=>{r.style.display='';r.classList.remove('scan-hit');});say('✖ Tidak ada transaksi untuk barcode "'+code+'".','err');beep(false);input.select();return;}
    beep(true);
    if(aktif){say('✔ '+found+' transaksi ditemukan. Barang sedang dipinjam — cek data lalu klik "Proses Kembali".','ok');const b=aktif.querySelector('.return-form button');if(b){b.focus();b.scrollIntoView({block:'center'});}}
    else{say('✔ '+found+' transaksi ditemukan (tidak ada yang sedang dipinjam).','ok');}
    input.value='';
  }

  function handle(input,code){
    code=String(code||'').trim();if(!code)return;
    const mode=input.dataset.scan;
    if(mode==='select')handleSelect(input,code);
    else if(mode==='filter')handleFilter(input,code);
    else if(mode==='submit'){input.value=code;input.form.submit();}
  }

  document.addEventListener('DOMContentLoaded',()=>{
    // Scanner fisik: mengetik kode lalu menekan Enter
    document.querySelectorAll('input[data-scan]').forEach(inp=>{
      if(inp.dataset.scan==='submit')return; // form pencarian submit sendiri saat Enter
      inp.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();handle(inp,inp.value);}});
    });
    const reset=document.getElementById('scanReset');
    if(reset)reset.addEventListener('click',()=>{document.querySelectorAll('tbody tr[data-codes]').forEach(r=>{r.style.display='';r.classList.remove('scan-hit');});say('');const i=document.getElementById('scanPinjam');if(i){i.value='';i.focus();}});

    // Kamera HP / webcam
    let scanner=null,overlay=null,camToken=0;
    function onEsc(e){if(e.key==='Escape')closeCam();}
    function closeCam(){
      camToken++;                       // batalkan proses start yang masih berjalan
      const sc=scanner,ov=overlay;
      scanner=null;overlay=null;
      document.removeEventListener('keydown',onEsc);
      if(ov)ov.remove();                // tutup tampilan lebih dulu, apa pun kondisi kamera
      if(sc){
        try{Promise.resolve(sc.stop()).catch(()=>{}).then(()=>{try{sc.clear();}catch(e){}});}
        catch(e){try{sc.clear();}catch(_){}}
      }
    }
    function loadLib(){
      return new Promise((res,rej)=>{
        if(window.Html5Qrcode)return res();
        const s=document.createElement('script');
        s.src='https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js';
        s.onload=res;s.onerror=()=>rej(new Error('Library kamera gagal dimuat. Periksa koneksi internet.'));
        document.head.appendChild(s);
      });
    }
    document.querySelectorAll('[data-camera-target]').forEach(btn=>{
      btn.addEventListener('click',async()=>{
        const input=document.getElementById(btn.dataset.cameraTarget);if(!input)return;
        if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){alert('Kamera hanya bisa dipakai lewat HTTPS atau http://localhost.');return;}
        if(overlay)closeCam();
        const token=++camToken;
        overlay=document.createElement('div');overlay.className='cam-overlay';
        overlay.innerHTML='<div class="cam-box"><div class="cam-head"><b>Arahkan kamera ke barcode</b><button type="button" class="btn tiny outline" id="camClose">✕ Tutup</button></div><div id="qr-reader"></div><small class="cam-msg" id="camMsg">Memuat kamera…</small></div>';
        document.body.appendChild(overlay);
        const msg=overlay.querySelector('#camMsg');
        overlay.querySelector('#camClose').addEventListener('click',closeCam);
        overlay.addEventListener('click',e=>{if(e.target===overlay)closeCam();});
        document.addEventListener('keydown',onEsc);
        try{
          await loadLib();
          if(token!==camToken)return;
          const F=Html5QrcodeSupportedFormats;
          const sc=new Html5Qrcode('qr-reader',{formatsToSupport:[F.CODE_128,F.CODE_39,F.EAN_13,F.EAN_8,F.UPC_A,F.QR_CODE],verbose:false});
          scanner=sc;
          await sc.start({facingMode:'environment'},{fps:10,qrbox:{width:280,height:140}},text=>{
            if(token!==camToken)return;
            closeCam();input.value=text;handle(input,text);
          },()=>{});
          if(token!==camToken){try{await sc.stop();sc.clear();}catch(e){}return;}
          msg.textContent='Posisikan barcode di dalam kotak.';
        }catch(err){
          if(token!==camToken)return;
          msg.textContent=((err&&err.message)?err.message:'Kamera tidak dapat diakses. Izinkan akses kamera di browser, lalu coba lagi.')+' Klik Tutup untuk keluar.';
        }
      });
    });
  });
})();
