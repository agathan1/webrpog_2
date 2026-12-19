document.addEventListener('DOMContentLoaded',()=>{
    document.querySelectorAll('[data-hero-slideshow]').forEach(slideshow=>{
        const slides=[...slideshow.querySelectorAll('.culinary-hero-slide')];
        if(slides.length<2)return;
        const position=slideshow.closest('.culinary-hero-art')?.querySelector('[data-hero-position]');
        let current=0;
        let timer=0;
        const showSlide=index=>{
            current=(index+slides.length)%slides.length;
            slides.forEach((slide,slideIndex)=>{
                const active=slideIndex===current;
                slide.classList.toggle('is-active',active);
            });
            if(position)position.textContent=`${current+1} / ${slides.length}`;
        };
        const stop=()=>{window.clearInterval(timer);timer=0;};
        const start=()=>{
            stop();
            if(!document.hidden&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches){
                timer=window.setInterval(()=>showSlide(current+1),6000);
            }
        };
        slideshow.closest('.culinary-hero-art')?.querySelector('[data-hero-previous]')?.addEventListener('click',()=>{showSlide(current-1);start();});
        slideshow.closest('.culinary-hero-art')?.querySelector('[data-hero-next]')?.addEventListener('click',()=>{showSlide(current+1);start();});
        document.addEventListener('visibilitychange',start);
        window.matchMedia('(prefers-reduced-motion: reduce)').addEventListener('change',start);
        start();
    });

    let navigating=false;
    window.addEventListener('pageshow',()=>{
        navigating=false;
        document.body.classList.remove('page-leaving');
    });
    document.addEventListener('click',event=>{
        if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
        const target=event.target instanceof Element?event.target:null;
        const link=target?.closest('a[href]');
        if(!link||link.hasAttribute('download')||link.target&&link.target!=='_self'||link.hasAttribute('data-bs-toggle'))return;
        let destination;
        try{destination=new URL(link.href,window.location.href)}catch{return}
        if(destination.origin!==window.location.origin)return;
        if(destination.pathname===window.location.pathname&&destination.search===window.location.search){
            if(destination.hash||destination.href===window.location.href)return;
        }
        event.preventDefault();
        if(navigating)return;
        navigating=true;
        document.body.classList.add('page-leaving');
        const delay=window.matchMedia('(prefers-reduced-motion: reduce)').matches?0:160;
        window.setTimeout(()=>window.location.assign(destination.href),delay);
    });

    const navToggles=[...document.querySelectorAll('[data-mobile-nav-toggle]')];
    const closeNavigation=()=>{
        document.body.classList.remove('admin-nav-open','store-nav-open');
        navToggles.forEach(toggle=>{
            toggle.setAttribute('aria-expanded','false');
            toggle.setAttribute('aria-label','Buka navigasi');
            document.getElementById(toggle.getAttribute('aria-controls'))?.classList.remove('is-open');
        });
    };
    navToggles.forEach(toggle=>toggle.addEventListener('click',()=>{
        const nav=document.getElementById(toggle.getAttribute('aria-controls'));
        if(!nav)return;
        const opening=toggle.getAttribute('aria-expanded')!=='true';
        closeNavigation();
        if(opening){
            toggle.setAttribute('aria-expanded','true');
            toggle.setAttribute('aria-label','Tutup navigasi');
            nav.classList.add('is-open');
            document.body.classList.add(nav.id==='admin-navigation'?'admin-nav-open':'store-nav-open');
        }
    }));
    document.querySelectorAll('[data-mobile-nav-close],.admin-navigation a,.store-links a').forEach(element=>{
        element.addEventListener('click',closeNavigation);
    });
    document.addEventListener('keydown',event=>{
        if(event.key==='Escape')closeNavigation();
    });

    document.querySelectorAll('form[onsubmit],form[data-confirm]').forEach(form=>form.addEventListener('submit',event=>{
        if(!confirm(form.dataset.confirm||'Yakin melanjutkan tindakan ini?'))event.preventDefault();
    }));

    // Cegah klik ganda: permintaan kedua untuk form yang sama diabaikan sementara yang pertama diproses.
    // (Tombol sengaja tidak di-disable agar nilai tombol tetap ikut terkirim.)
    document.addEventListener('submit',event=>{
        const form=event.target;
        if(!(form instanceof HTMLFormElement)||event.defaultPrevented||form.method.toLowerCase()!=='post')return;
        if(form.dataset.submitting==='1'){event.preventDefault();return;}
        form.dataset.submitting='1';
        window.setTimeout(()=>{delete form.dataset.submitting;},8000);
    });
    window.addEventListener('pageshow',()=>{
        document.querySelectorAll('form[data-submitting]').forEach(form=>{delete form.dataset.submitting;});
    });

    const search=document.querySelector('#product-search');
    if(!search)return;
    const cards=[...document.querySelectorAll('.product-item[data-product-name]')];
    const categories=[...document.querySelectorAll('.product-category')];
    const filterProducts=()=>{
        const query=search.value.trim().toLocaleLowerCase();
        cards.forEach(card=>{card.hidden=!card.dataset.productName.includes(query);});
        categories.forEach(category=>{
            const visible=!!category.querySelector('.product-item:not([hidden])');
            category.hidden=!visible;
            const emptyMessage=category.querySelector('.product-search-empty');
            if(emptyMessage)emptyMessage.hidden=visible||!query;
        });
    };
    search.addEventListener('input',filterProducts);
    document.addEventListener('keydown',event=>{
        if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){
            event.preventDefault();
            search.focus();
        }
        if(event.key==='Escape'&&document.activeElement===search){
            search.value='';
            filterProducts();
            search.blur();
        }
    });
});