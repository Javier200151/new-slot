(() => {
    'use strict';
    const panels = document.querySelectorAll('[data-sqa-chart-panel]');
    if (!panels.length) return;
    panels.forEach(panel => {
    const selector = panel.querySelector('[data-sqa-chart-select]');
    const canvas = panel.querySelector('[data-sqa-chart-canvas]');
    const chartWrap = panel.querySelector('[data-sqa-canvas-wrap]');
    const table = panel.querySelector('[data-sqa-table]');
    const raw = panel.querySelector('[data-sqa-chart-dataset]');
    let rows = [];
    try { rows = JSON.parse(raw.textContent || '[]'); } catch { rows = []; }
    rows = rows.filter(r => r && typeof r.label === 'string' && Number.isFinite(Number(r.total)))
        .map(r => ({label: r.label, total: Number(r.total), compare_total: r.compare_total === undefined ? null : Number(r.compare_total), url: /^https?:\/\//.test(r.url || '') ? r.url : null}));
    const pal = ['#e7a14b','#5ba8a6','#9a8ad4','#e17f7c','#6c93b9','#bfc078','#c98eae','#8cbea0','#d3ac83','#7b9fbb','#a2b3c2','#f1cb73','#97a4e3','#e5a099','#c9b36f','#90caca'];
    const hasCompare = rows.some(r => r.compare_total !== null && Number.isFinite(r.compare_total));
    let interactive = [];
    const ctx = canvas.getContext('2d');
    function setup() {
        const cssWidth = Math.max(300, canvas.clientWidth || 900);
        const cssHeight = Math.max(290, Math.min(580, cssWidth * 0.55));
        const dpr = Math.min(2, window.devicePixelRatio || 1);
        canvas.width = Math.round(cssWidth * dpr);
        canvas.height = Math.round(cssHeight * dpr);
        ctx.setTransform(dpr,0,0,dpr,0,0);
        return {w:cssWidth,h:cssHeight};
    }
    function label(text,x,y,maxWidth=240,align='left') {
        ctx.fillStyle = '#d7e2e5'; ctx.textAlign = align; ctx.textBaseline = 'middle';
        ctx.font = '12px system-ui, sans-serif';
        const cut = String(text).length > 32 ? String(text).slice(0,29) + '…' : String(text);
        ctx.fillText(cut,x,y,maxWidth);
    }
    function draw() {
        const type = selector.value;
        chartWrap.hidden = type === 'table'; table.hidden = type !== 'table';
        const note = chartWrap.querySelector('[data-sqa-chart-note]');
        note.textContent = ['pie','doughnut'].includes(type)
            ? 'Pastel y dona muestran solo el primer periodo y hasta 16 categorías. Para comparar periodos, utiliza barras o líneas.'
            : 'Para examinar todos los registros, elige Tabla. Haz clic sobre un elemento con enlace para abrirlo.';
        if (type === 'table' || !ctx) return;
        const {w,h} = setup();
        ctx.clearRect(0,0,w,h); interactive = [];
        const data = rows.slice(0, type === 'pie' || type === 'doughnut' ? 16 : 40);
        if (!data.length) { label('No hay datos verificables para esta consulta.',w/2,h/2,450,'center'); return; }
        const max = Math.max(1,...data.flatMap(r=>hasCompare ? [Math.max(0,r.total),Math.max(0,r.compare_total||0)] : [Math.max(0,r.total)]));
        const sum = data.reduce((a,r)=>a+Math.max(0,r.total),0);
        if (type === 'horizontal') {
            const left = Math.min(w*0.43,230), right = 66, top=24;
            const gap = Math.min(35,(h-40)/data.length);
            data.forEach((r,i) => {
                const y = top + gap*i, length = Math.max(0,r.total)/max*(w-left-right);
                label(r.label,10,y+gap*.36,left-14);
                if(hasCompare){
                    const second=Math.max(0,r.compare_total||0)/max*(w-left-right);
                    const height=Math.max(2,(gap-6)/2);
                    ctx.fillStyle='#e7a14b';ctx.fillRect(left,y+1,length,height);
                    ctx.fillStyle='#5ba8a6';ctx.fillRect(left,y+2+height,second,height);
                    label(`${r.total} / ${r.compare_total}`,left+Math.max(length,second)+5,y+gap*.35,64);
                    interactive.push({kind:'rect',x:left,y:y+1,w:Math.max(length,second),h:height*2+2,row:r});
                } else {
                    ctx.fillStyle=pal[i%pal.length]; ctx.fillRect(left,y+2,length,Math.max(5,gap-6));
                    label(r.total.toLocaleString('es-ES'),left+length+5,y+gap*.35,62);
                    interactive.push({kind:'rect',x:left,y:y+2,w:length,h:Math.max(5,gap-6),row:r});
                }
            });
        } else if (type === 'pie' || type === 'doughnut') {
            if (!sum) { label('No hay valores positivos para este gráfico.',w/2,h/2,400,'center'); return; }
            const radius=Math.min(h*0.38,w*0.25),cx=Math.min(w*0.34,radius+24),cy=h/2;
            let start=-Math.PI/2;
            data.forEach((r,i)=>{
                const arc=Math.max(0,r.total)/sum*Math.PI*2;
                if (!arc) return;
                ctx.beginPath();ctx.moveTo(cx,cy);ctx.arc(cx,cy,radius,start,start+arc);ctx.closePath();
                ctx.fillStyle=pal[i%pal.length];ctx.fill();interactive.push({kind:'arc',cx,cy,radius,start,end:start+arc,row:r});
                start+=arc;
            });
            if(type==='doughnut'){ctx.beginPath();ctx.arc(cx,cy,radius*.54,0,Math.PI*2);ctx.fillStyle='#10212c';ctx.fill();}
            data.slice(0,16).forEach((r,i)=>{
                const y=18+i*Math.min(26,(h-30)/Math.min(data.length,16));
                ctx.fillStyle=pal[i%pal.length];ctx.fillRect(cx+radius+26,y,10,10);
                label(`${r.label} · ${sum?Math.round(Math.max(0,r.total)/sum*100):0}%`,cx+radius+43,y+5,w-(cx+radius+50));
            });
        } else {
            const left=48,top=28,right=22,bottom=95;
            const plotW=w-left-right,plotH=h-top-bottom;
            ctx.strokeStyle='#405461';ctx.lineWidth=1;
            ctx.beginPath();ctx.moveTo(left,top);ctx.lineTo(left,h-bottom);ctx.lineTo(w-right,h-bottom);ctx.stroke();
            for(let t=0;t<=4;t++){
                const value=max*t/4,y=h-bottom-plotH*t/4;
                ctx.strokeStyle='#2e424e';ctx.beginPath();ctx.moveTo(left,y);ctx.lineTo(w-right,y);ctx.stroke();
                label(value.toFixed(max<5?1:0),4,y,40);
            }
            const dx=plotW/data.length;
            let previous=null;
            const points=data.map((r,i)=>({x:left+dx*(i+.5),y:h-bottom-Math.max(0,r.total)/max*plotH,row:r}));
            if(type==='area' && points.length){
                ctx.beginPath();ctx.moveTo(points[0].x,h-bottom);points.forEach(p=>ctx.lineTo(p.x,p.y));ctx.lineTo(points.at(-1).x,h-bottom);ctx.closePath();ctx.fillStyle='#dca45255';ctx.fill();
            }
            if(type==='line'||type==='area'){
                ctx.beginPath();points.forEach((p,i)=>i?ctx.lineTo(p.x,p.y):ctx.moveTo(p.x,p.y));ctx.strokeStyle='#e7a14b';ctx.lineWidth=2;ctx.stroke();
                if(hasCompare){
                    const compared=points.map(p=>({x:p.x,y:h-bottom-Math.max(0,p.row.compare_total||0)/max*plotH}));
                    ctx.beginPath();compared.forEach((p,i)=>i?ctx.lineTo(p.x,p.y):ctx.moveTo(p.x,p.y));ctx.strokeStyle='#5ba8a6';ctx.lineWidth=2;ctx.stroke();
                }
            }
            points.forEach((p,i)=>{
                const r=p.row;
                if(type==='bar'){
                    const bw=Math.max(2,dx*(hasCompare?.34:.7)), bx=p.x-(hasCompare?bw: bw/2);
                    ctx.fillStyle=hasCompare?'#e7a14b':pal[i%pal.length];ctx.fillRect(bx,p.y,bw,h-bottom-p.y);
                    interactive.push({kind:'rect',x:bx,y:p.y,w:bw,h:h-bottom-p.y,row:r});
                    if(hasCompare){
                        const y2=h-bottom-Math.max(0,r.compare_total||0)/max*plotH;
                        ctx.fillStyle='#5ba8a6';ctx.fillRect(p.x,y2,bw,h-bottom-y2);
                        interactive.push({kind:'rect',x:p.x,y:y2,w:bw,h:h-bottom-y2,row:r});
                    }
                }else {
                    ctx.beginPath();ctx.arc(p.x,p.y,Math.max(4,Math.min(7,dx*.22)),0,Math.PI*2);ctx.fillStyle=hasCompare?'#e7a14b':pal[i%pal.length];ctx.fill();
                    interactive.push({kind:'point',x:p.x,y:p.y,row:r});
                    if(hasCompare){
                        const y2=h-bottom-Math.max(0,r.compare_total||0)/max*plotH;
                        ctx.beginPath();ctx.arc(p.x,y2,Math.max(4,Math.min(7,dx*.22)),0,Math.PI*2);ctx.fillStyle='#5ba8a6';ctx.fill();
                        interactive.push({kind:'point',x:p.x,y:y2,row:r});
                    }
                }
                if(i%Math.ceil(data.length/12)===0){
                    ctx.save();ctx.translate(p.x,h-bottom+8);ctx.rotate(-.63);label(r.label,0,0,82);ctx.restore();
                }
            });
        }
    }
    canvas.addEventListener('click',e=>{
        const rect=canvas.getBoundingClientRect();const x=(e.clientX-rect.left)*canvas.width/rect.width/(Math.min(2,window.devicePixelRatio||1));
        const y=(e.clientY-rect.top)*canvas.height/rect.height/(Math.min(2,window.devicePixelRatio||1));
        for(const target of interactive){
            let inside=false;
            if(target.kind==='rect')inside=x>=target.x&&x<=target.x+target.w&&y>=target.y&&y<=target.y+target.h;
            if(target.kind==='point')inside=Math.hypot(x-target.x,y-target.y)<10;
            if(target.kind==='arc'){const angle=Math.atan2(y-target.cy,x-target.cx),a=angle < -Math.PI/2 ? angle+Math.PI*2:angle;
                inside=Math.hypot(x-target.cx,y-target.cy)<=target.radius && a>=target.start && a<=target.end;}
            if(inside && target.row.url){window.location.assign(target.row.url);return;}
        }
    });
    function download(blob,name){const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=name;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),2000);}
    panel.querySelector('[data-sqa-csv]').addEventListener('click',()=>{
        function safe(s){let v=String(s??'');if(/^[=+\-@\t\r]/.test(v))v="'"+v;return '"'+v.replace(/"/g,'""')+'"';}
        const csv='\uFEFFConcepto;Valor'+(hasCompare?';Periodo comparado':'')+'\r\n'
          +rows.map(r=>safe(r.label)+';'+safe(r.total)+(hasCompare?';'+safe(r.compare_total??0):'')).join('\r\n');
        download(new Blob([csv],{type:'text/csv;charset=utf-8'}),'sqa-estadisticas.csv');
    });
    panel.querySelector('[data-sqa-png]').addEventListener('click',()=>{
        if(selector.value==='table'){const previous=selector.value;selector.value='horizontal';draw();canvas.toBlob(blob=>{if(blob)download(blob,'sqa-estadisticas.png');selector.value=previous;draw();});}
        else canvas.toBlob(blob=>{if(blob)download(blob,'sqa-estadisticas.png');});
    });
    selector.addEventListener('change',()=>{draw();document.querySelectorAll('input[name=chart]').forEach(input=>input.value=selector.value);const url=new URL(location.href);url.searchParams.set('chart',selector.value);history.replaceState(null,'',url);});

    window.addEventListener('resize',()=>{if(selector.value!=='table')draw();});
    draw();
    });
    const metricSelect=document.querySelector('#sqa-explorer-metrics select[name="extra_metric"]');
    const extraAddonOptions=document.querySelector('[data-addon-options-extra]');
    if(metricSelect && extraAddonOptions){
        const toggleAddonOptions=()=>{extraAddonOptions.hidden=!['addons','addons_unused'].includes(metricSelect.value);};
        metricSelect.addEventListener('change',toggleAddonOptions);
        toggleAddonOptions();
    }
    const analysis=document.getElementById('adv-analysis');
    if(analysis){
        const compare=document.querySelector('[data-advanced-compare]');
        const domain=document.getElementById('adv-domain');
        const form=document.getElementById('sqa-advanced-form');
        const categories={participants:'players',weekdays:'players',companions:'players',shared_squads:'players',event_list:'events',event_players:'events',activities:'events',maps_players:'maps',metopas:'metopas',courses_frequency:'courses',maps_frequency:'maps',addons_frequency:'addons',odin_player:'odin'};
        const supplied=new URL(location.href).searchParams.get('domain');
        domain.value=Array.from(domain.options).some(o=>o.value===supplied)?supplied:(categories[analysis.value]||'players');
        function updateFocus(){
            for(const opt of analysis.options){
                const allowed=(opt.dataset.domains||'').split(',').includes(domain.value);
                opt.hidden=!allowed;opt.disabled=!allowed;
            }
            if(analysis.selectedOptions[0]?.disabled)analysis.value=Array.from(analysis.options).find(o=>!o.disabled)?.value||'participants';
            compare.hidden=!['companions','shared_squads'].includes(analysis.value);
            const addonOptions=document.querySelector('[data-addon-options-advanced]');
            if(addonOptions)addonOptions.hidden=analysis.value!=='addons_frequency';
            // Una concesión de metopa no pertenece a un evento, mapa, slot o addon.
            const unrelated=['adv-event','adv-activity','adv-weekday','adv-role','adv-type','adv-map','adv-campaign','adv-platform','adv-editor','adv-addon','adv-squad'];
            const metopa=document.getElementById('adv-metopa');
            metopa.disabled=analysis.value!=='metopas';metopa.closest('.sqa-advanced__field').hidden=metopa.disabled;
            const odinMetric=document.getElementById('adv-odin-metric');
            odinMetric.disabled=analysis.value!=='odin_player';odinMetric.closest('.sqa-advanced__field').hidden=odinMetric.disabled;
            const squad=document.getElementById('adv-squad');
            squad.disabled=!['companions','shared_squads'].includes(analysis.value);squad.closest('.sqa-advanced__field').hidden=squad.disabled;
            for(const id of unrelated.filter(x=>x!=='adv-squad')){
                const field=document.getElementById(id),disabled=analysis.value==='metopas' || (analysis.value==='odin_player' && ['adv-event','adv-activity','adv-weekday','adv-role','adv-addon'].includes(id));
                field.disabled=disabled;
                field.closest('.sqa-advanced__field').hidden=disabled;
            }
        }
        domain.addEventListener('change',()=>{
            if(domain.value==='courses'){
                const types=document.getElementById('adv-type');
                const course=Array.from(types.options).find(o=>o.textContent.trim().toUpperCase()==='CURSO');
                if(course)types.value=course.value;
            }else if(domain.value==='addons'){
                const addons=document.getElementById('adv-addon');
                if(!addons.value && addons.options.length>1)addons.focus();
            }
            updateFocus();
        });
        analysis.addEventListener('change',updateFocus);updateFocus();
    }
})();
