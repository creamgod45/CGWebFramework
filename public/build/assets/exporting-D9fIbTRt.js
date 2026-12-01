const __vite__mapDeps=(i,m=__vite__mapDeps,d=(m.f||(m.f=["assets/exporting-BKMhRa64.js","assets/rolldown-runtime-DoHqwKmD.js","assets/Component-CostqIKT.js","assets/Root-fRNv1oxC.js","assets/Theme-DdmiDETy.js","assets/DefaultTheme-q8sDRFHV.js","assets/CanvasRenderer-DZc2ZvY0.js","assets/TextLayout-9gWpJ24S.js","assets/SvgExport-BkZkN6fc.js","assets/app-q2nO5fj3.js"])))=>i.map(i=>d[i]);
import{c as e,t}from"./app-q2nO5fj3.js";import{ut as n}from"./Component-CostqIKT.js";var r=`/build/assets/standalone-DOtESEKp.js`;function i(e){let t=e.style?.background;return/^#[0-9a-f]{3,8}$|^rgba?\(/i.test(t||``)?t:`#ffffff`}var a=[`export`,`source`,`refresh`,`sync`,`hook`];function o(e){let t={...e};return a.forEach(e=>{delete t[e]}),t}function s(e){return String(e).replace(/[&<>"']/g,e=>({"&":`&amp;`,"<":`&lt;`,">":`&gt;`,'"':`&quot;`,"'":`&#39;`})[e])}function c(e){return JSON.stringify(e).replace(/</g,`\\u003c`).replace(/\u2028/g,`\\u2028`).replace(/\u2029/g,`\\u2029`)}function l({spec:e,rows:t,script:n,title:r=``,height:a=`420px`,readout:l=!1}){let u={spec:o(e),rows:t},d=e.time?.ranges||[],f=i(e),p=/^[\d.]+(px|rem|em|vh|%)$/.test(String(a))?a:`420px`,m=String(n).replace(/<\/script/gi,`<\\/script`);return`<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="generator" content="CGWebFramework chart export">
<title>${s(r||e.export?.filename||`chart`)}</title>
<style>
  :root { color-scheme: light; }
  body { margin: 0; padding: 24px; background: ${f}; color: #0f172a;
         font-family: ${e.style?.fontFamily?`"${s(e.style.fontFamily)}", `:``}system-ui, -apple-system, "Segoe UI", "PingFang TC", "Microsoft JhengHei", sans-serif; }
  .cg-chart { max-width: 1200px; margin: 0 auto; }
  .cg-chart__title { margin: 0 0 12px; font-size: 18px; font-weight: 600; }
  .cg-chart__toolbar { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
  .cg-chart__toolbar button { border: 1px solid #cbd5e1; background: #fff; color: #334155; border-radius: 6px;
         padding: 4px 10px; font: inherit; font-size: 12px; cursor: pointer; }
  .cg-chart__toolbar button:hover { background: #f1f5f9; }
  .cg-chart__toolbar button[aria-pressed="true"] { background: #0f172a; border-color: #0f172a; color: #fff; }
  .cg-chart__canvas { width: 100%; height: ${p}; }
  .cg-chart__readout { display: grid; gap: 4px; margin-top: 8px; min-height: 2rem; padding: 8px;
         border-radius: 6px; background: #f8fafc; font-size: 12px; }
  .cg-chart__readout-title { font-weight: 600; }
  .cg-chart__readout-row { display: flex; align-items: center; gap: 8px; }
  .cg-chart__readout-row strong { margin-left: auto; font-variant-numeric: tabular-nums; }
  .cg-chart__swatch { display: inline-block; width: 10px; height: 10px; border-radius: 999px; }
  .cg-chart__status { margin-top: 8px; padding: 8px; border-radius: 6px; background: #fff1f2; color: #be123c; font-size: 12px; }
</style>
</head>
<body>
<main class="cg-chart" data-chart-standalone>
${r?`  <h1 class="cg-chart__title">${s(r)}</h1>\n`:``}${d.length?`  <div class="cg-chart__toolbar" role="group" aria-label="時間範圍">${d.map(e=>`<button type="button" data-chart-range="${s(e)}">${s(e===`all`?`全部`:e)}</button>`).join(``)}</div>\n`:``}  <div class="cg-chart__canvas" data-chart-canvas></div>
${l?`  <div class="cg-chart__readout" data-chart-readout aria-live="polite"></div>
`:``}  <div class="cg-chart__status" data-chart-status hidden></div>
</main>
<script type="application/json" data-chart-payload>${c(u)}<\/script>
<script>${m}<\/script>
</body>
</html>
`}var u={"notosans-tc":()=>t(()=>import(`./notosans-tc-CBaox06u.js`),[]),"notosans-sc":()=>t(()=>import(`./notosans-sc-CusnHrjs.js`),[]),"notosans-jp":()=>t(()=>import(`./notosans-jp-CrroZgye.js`),[]),"notosans-kr":()=>t(()=>import(`./notosans-kr-DDlegwjK.js`),[]),"cairo-arabic":()=>t(()=>import(`./cairo-arabic-54OKucUz.js`),[]),"opensans-cyrillic":()=>t(()=>import(`./opensans-cyrillic-DYqHRMCN.js`),[]),"rubik-hebrew":()=>t(()=>import(`./rubik-hebrew-KMdh0KSy.js`),[]),"sarabun-thai":()=>t(()=>import(`./sarabun-thai-DGvAJWIQ.js`),[])};async function d(r,a){let{root:o,spec:s}=r,c=await t(()=>import(`./exporting-BKMhRa64.js`).then(e=>e.t),__vite__mapDeps([0,1,2,3,4,5,6,7,8,9])),l={};s.dateField&&(l[s.dateField]=s.label||`date`),s.categoryField&&(l[s.categoryField]=s.categoryField),s.series.forEach(e=>{l[e.key]=e.name});let d={filePrefix:s.export.filename||`chart`,dataSource:a,dataFields:e(l).length?l:void 0,dateFields:s.dateField?[s.dateField]:void 0,dateFormat:`yyyy-MM-dd`,pdfOptions:{addURL:!1},backgroundColor:n(i(s)),backgroundOpacity:1};return s.export.font&&u[s.export.font]&&(d.pdfOptions.font=(await u[s.export.font]()).default),c.Exporting.new(o,d)}var f=null;async function p(){f??=fetch(r).then(e=>{if(!e.ok)throw Error(`standalone chart script `+e.status);return e.text()}).catch(e=>{throw f=null,e});let e=await f;if(/^\s*import\s|\bimport\s*\(\s*["']\/@/m.test(e.slice(0,4e3)))throw Error(`互動 HTML 匯出需要正式建置的資源（npm run build）`);return e}function m(e,t){let n=URL.createObjectURL(new Blob([t],{type:`text/html;charset=utf-8`})),r=document.createElement(`a`);r.href=n,r.download=e,document.body.append(r),r.click(),r.remove(),setTimeout(()=>URL.revokeObjectURL(n),1e3)}async function h({spec:e,rows:t,element:n}){let r=await p(),i=n.querySelector(`.cg-chart__title`)?.textContent?.trim()||n.getAttribute(`aria-label`)||``,a=n.style.getPropertyValue(`--cg-chart-height`).trim()||`420px`;m((e.export?.filename||`chart`)+`.html`,l({spec:e,rows:t,script:r,title:i,height:a,readout:!!n.querySelector(`[data-chart-readout]`)}))}export{d as createExporting,h as downloadStandalone};