<?php
/**
 * Plugin Name: Smart Weed Management Planner (Single File)
 * Description: A single-file WordPress plugin / shortcode that provides a professional Smart Weed Management Planner UI with client-side CSV and PDF export (jsPDF + html2canvas) and a Vue.js frontend.
 * Version: 1.0
 * Author: Khadim Hussain Shah
 */

if (!defined('ABSPATH')) exit; // Exit if accessed directly

// Register shortcode [smart_weed_planner]
function swmp_register_shortcode($atts = []){
    // Allow optional attributes in future
    $atts = shortcode_atts(array(
        'title' => 'Smart Weed Management Planner'
    ), $atts, 'smart_weed_planner');

    // Output the app container and necessary script/style tags inline so it's a single-file snippet/plugin
    ob_start();
    ?>
    <div id="swmp-app" class="swmp-root">
      <!-- Header -->
      <div class="swmp-card">
        <h2 class="swmp-title"><?= esc_html($atts['title']) ?></h2>
        <p class="swmp-sub">Plan precise weed control — reduce chemical use, save money, and protect yields.</p>

        <div id="swmp-vue-root">
          <!-- Vue app will mount here -->
        </div>

        <div class="swmp-footer">
          <small>Client-side CSV & PDF export • Works in modern browsers</small>
        </div>
      </div>
    </div>

    <style>
    /* Minimal, professional styles */
    .swmp-root{font-family:system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,'Noto Sans',sans-serif;max-width:980px;margin:18px auto;padding:12px}
    .swmp-card{background:linear-gradient(180deg,#ffffff,#fbfdff);border-radius:12px;box-shadow:0 8px 32px rgba(20,40,80,0.08);padding:22px;border:1px solid rgba(23,45,78,0.04)}
    .swmp-title{margin:0;font-size:22px;color:#0f1724}
    .swmp-sub{margin:6px 0 16px;color:#475569}
    .swmp-grid{display:grid;grid-template-columns:1fr 420px;gap:18px}
    .swmp-section{background:#fff;padding:12px;border-radius:8px;border:1px solid rgba(15,23,42,0.04)}
    .swmp-field{display:flex;flex-direction:column;margin-bottom:10px}
    .swmp-label{font-size:13px;color:#334155;margin-bottom:6px}
    .swmp-input, .swmp-select, .swmp-text{padding:10px;border-radius:6px;border:1px solid #e6e9ef;font-size:14px}
    .swmp-btn{padding:10px 12px;border-radius:8px;border:none;background:#0ea5a4;color:white;font-weight:600;cursor:pointer}
    .swmp-btn.secondary{background:#334155}
    .swmp-outputs{margin-top:10px}
    .swmp-plan{padding:10px;border-radius:8px;background:linear-gradient(180deg,#fbfcff,#ffffff);border:1px dashed rgba(15,23,42,0.06)}
    .swmp-row{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid rgba(15,23,42,0.03)}
    .swmp-small{font-size:12px;color:#64748b}
    @media(max-width:900px){.swmp-grid{grid-template-columns:1fr}.swmp-card{padding:16px}}
    </style>

    <!-- Load Vue 3, jsPDF, html2canvas from CDN -->
    <script src="https://unpkg.com/vue@3/dist/vue.global.prod.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <script>
    (function(){
      const { createApp, ref, computed } = Vue;

      // Simple rules database for recommendations (client-side demo)
      const HERBICIDE_DB = [
        { id:1, name: 'Glyphosate (contact/herb)', crops: ['wheat','corn','rice','sugarcane','soybean'], weeds: ['broadleaf','grass','mixed'], ratePerHa: 1.5, notes: 'General purpose systemic herbicide. Follow label.'},
        { id:2, name: '2,4-D (broadleaf control)', crops: ['wheat','corn','rice'], weeds: ['broadleaf'], ratePerHa: 0.8, notes: 'Selective for broadleaf. Best in fall applications.'},
        { id:3, name: 'Clethodim (grass control)', crops: ['soybean','sugarcane','corn'], weeds: ['grass'], ratePerHa: 0.4, notes: 'Post-emergence grass control.'},
        { id:4, name: 'Pendimethalin (pre-emergence)', crops: ['wheat','corn','rice','soybean'], weeds: ['grass','broadleaf'], ratePerHa: 1.0, notes: 'Pre-emergent soil active.'},
      ];

      // helper: recommend by simple matching of crop and weed
      function recommend(crop, weed, season, fieldHa){
        crop = crop ? crop.toLowerCase(): '';
        weed = weed ? weed.toLowerCase(): '';
        // first prefer exact weed match
        let matches = HERBICIDE_DB.filter(h=> h.crops.includes(crop) && (h.weeds.includes(weed) || h.weeds.includes('mixed')));
        if(matches.length===0){
          matches = HERBICIDE_DB.filter(h=> h.crops.includes(crop));
        }
        if(matches.length===0) matches = HERBICIDE_DB.slice(0,2);

        // compute dosage total per field
        const plan = matches.map(m=>{
          // adjust rate slightly by season: fall reduces rate by 10% for some herbicides as carrier works better
          let seasonalFactor = (season==='fall')?0.9:1.0;
          // adjust for field size
          const totalKg = (m.ratePerHa * seasonalFactor) * fieldHa; // units = L or kg per hectare depending on product
          return Object.assign({}, m, { seasonalFactor, totalKg: Number(totalKg.toFixed(3)) });
        });

        return plan;
      }

      createApp({
        setup(){
          const crop = ref('wheat');
          const weed = ref('broadleaf');
          const fieldHa = ref(1.0);
          const season = ref('fall');
          const droneFileName = ref('');
          const droneData = ref(null);
          const notes = ref('');
          const planTimestamp = ref(null);

          const plan = computed(()=> recommend(crop.value, weed.value, season.value, Number(fieldHa.value || 0)));

          function generatePlan(){
            planTimestamp.value = new Date().toISOString();
          }

          // CSV export (client-side)
          function exportCSV(){
            const rows = [];
            rows.push(['Generated At', planTimestamp.value || new Date().toISOString()]);
            rows.push(['Crop', crop.value]);
            rows.push(['Weed', weed.value]);
            rows.push(['Season', season.value]);
            rows.push(['Field (ha)', fieldHa.value]);
            rows.push([]);
            rows.push(['Herbicide','RatePerHa','SeasonalFactor','TotalForField','Notes']);
            plan.value.forEach(p => rows.push([p.name, p.ratePerHa, p.seasonalFactor, p.totalKg, p.notes]));
            // Convert to CSV string
            const csvContent = rows.map(r=> r.map(cell=> '"'+String(cell||'').replace(/"/g,'""')+'"').join(',')).join('\n');
            const blob = new Blob([csvContent], {type: 'text/csv;charset=utf-8;'});
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `weedplan_${(planTimestamp.value||new Date().toISOString()).replace(/[:.]/g,'-')}.csv`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
          }

          // PDF export (client-side) using html2canvas + jsPDF
          async function exportPDF(){
            const el = document.getElementById('swmp-plan-card');
            if(!el) return alert('Plan area not found');
            const canvas = await html2canvas(el, {scale:2});
            const imgData = canvas.toDataURL('image/png');
            const { jsPDF } = window.jspdf;
            const pdf = new jsPDF({orientation:'portrait', unit:'pt', format:'a4'});
            const pageWidth = pdf.internal.pageSize.getWidth();
            const pageHeight = pdf.internal.pageSize.getHeight();
            // calculate dims keeping aspect
            const img = new Image();
            img.src = imgData;
            img.onload = function(){
              const ratio = Math.min(pageWidth / img.width, pageHeight / img.height);
              const imgW = img.width * ratio;
              const imgH = img.height * ratio;
              pdf.addImage(imgData, 'PNG', (pageWidth - imgW)/2, 20, imgW, imgH);
              const filename = `weedplan_${(planTimestamp.value||new Date().toISOString()).replace(/[:.]/g,'-')}.pdf`;
              pdf.save(filename);
            };
          }

          // handle drone file upload (CSV or GeoJSON) - we'll parse basic CSV points as example
          function handleDroneFile(e){
            const file = e.target.files[0];
            if(!file) return;
            droneFileName.value = file.name;
            const reader = new FileReader();
            reader.onload = function(ev){
              const text = ev.target.result;
              // Try basic CSV parse for coordinates
              try{
                const lines = text.split(/\r?\n/).filter(Boolean);
                const data = lines.map(l=> l.split(/[;,]/).map(s=>s.trim()));
                droneData.value = { file: file.name, rows: data }; 
              }catch(err){
                droneData.value = null;
              }
            };
            reader.readAsText(file);
          }

          // quick sample to simulate drone-derived area estimate: if droneData rows exist -> estimate area
          const droneAreaEstimate = computed(()=>{
            if(!droneData.value) return null;
            // naive: use number of points to estimate coverage
            const pts = droneData.value.rows.length;
            return (pts >= 4) ? Number((pts * 0.02).toFixed(2)) : Number((pts * 0.01).toFixed(2)); // hectares
          });

          return { crop, weed, fieldHa, season, plan, generatePlan, exportCSV, exportPDF, handleDroneFile, droneFileName, droneData, droneAreaEstimate, notes, planTimestamp };
        },
        template: `
        <div class="swmp-grid">
          <div>
            <div class="swmp-section">
              <div class="swmp-field"><label class="swmp-label">Crop type</label><select v-model="crop" class="swmp-select"><option value="wheat">Wheat</option><option value="corn">Corn</option><option value="rice">Rice</option><option value="soybean">Soybean</option><option value="sugarcane">Sugarcane</option></select></div>
              <div class="swmp-field"><label class="swmp-label">Dominant weed type</label><select v-model="weed" class="swmp-select"><option value="broadleaf">Broadleaf</option><option value="grass">Grass</option><option value="mixed">Mixed</option></select></div>
              <div class="swmp-field"><label class="swmp-label">Field size (hectares)</label><input type="number" step="0.1" min="0" v-model="fieldHa" class="swmp-input"/></div>
              <div class="swmp-field"><label class="swmp-label">Preferred season</label><select v-model="season" class="swmp-select"><option value="fall">Fall</option><option value="spring">Spring</option></select></div>

              <div class="swmp-field"><label class="swmp-label">Drone mapping (optional)</label><input type="file" accept=".csv,.geojson,.json" @change="handleDroneFile" class="swmp-input"/></div>
              <div class="swmp-field"><label class="swmp-label">Notes / Considerations</label><textarea v-model="notes" rows="3" class="swmp-text"></textarea></div>

              <div style="display:flex;gap:8px;margin-top:8px">
                <button class="swmp-btn" @click.prevent="generatePlan">Generate Plan</button>
                <button class="swmp-btn secondary" @click.prevent="exportCSV">Export CSV</button>
                <button class="swmp-btn secondary" @click.prevent="exportPDF">Download PDF</button>
              </div>
            </div>

            <div class="swmp-section" style="margin-top:12px">
              <h4 style="margin:0 0 8px 0">Seasonal Calendar</h4>
              <div class="swmp-small">Fall: ideal for pre-emergence and systemic products. Spring: use targeted post-emergence when weeds are young.</div>
              <ul style="margin-top:8px;padding-left:18px">
                <li><b>Fall</b> — Pre-emergent in early fall, systemic follow-up before heavy frosts.</li>
                <li><b>Spring</b> — Post-emergent when weeds are actively growing; consider split applications.</li>
              </ul>
            </div>

          </div>

          <div>
            <div id="swmp-plan-card" class="swmp-section" style="min-height:180px">
              <h3 style="margin-top:0">Weed Management Plan <span style="float:right;font-size:12px;color:#64748b">{{ planTimestamp ? new Date(planTimestamp).toLocaleString() : 'Not generated' }}</span></h3>
              <div v-if="droneData" class="swmp-small">Drone file: {{ droneFileName }} • Estimate area from drone: {{ droneAreaEstimate }} ha</div>
              <div class="swmp-outputs" style="margin-top:8px">
                <div v-for="p in plan" :key="p.id" class="swmp-plan">
                  <div class="swmp-row"><div><b>{{ p.name }}</b><div class="swmp-small">{{ p.notes }}</div></div><div style="text-align:right"><div><b>{{ p.totalKg }}</b> units</div><div class="swmp-small">Per field (approx)</div></div></div>
                </div>

                <div style="margin-top:10px" class="swmp-small">Additional notes: {{ notes || '—' }}</div>
              </div>

              <div style="margin-top:12px">
                <strong>Summary:</strong>
                <div class="swmp-small">This plan offers suggested herbicide choices and approximate quantities for the field you described. Always follow the product label and local regulations.</div>
              </div>
            </div>
          </div>
        </div>
        `
      }).mount('#swmp-vue-root');
    })();
    </script>

    <?php
    return ob_get_clean();
}
add_shortcode('smart_weed_planner', 'swmp_register_shortcode');

// Provide an admin notice option to remind user this is a single-file plugin (optional)
function swmp_admin_notice(){
    if(!current_user_can('activate_plugins')) return;
    echo '<div class="notice notice-info is-dismissible"><p>Smart Weed Management Planner shortcode <code>[smart_weed_planner]</code> is ready. Paste the shortcode into any post or page.</p></div>';
}
add_action('admin_notices', 'swmp_admin_notice');

// End of single-file plugin
