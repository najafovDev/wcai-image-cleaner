(function () {
  function qs(form){const fd=new FormData(form);return new URLSearchParams([...fd.entries()]).toString();}
  function setHTML(id,html){const el=document.getElementById(id);if(el) el.innerHTML=html;}
  function setText(id,txt){const el=document.getElementById(id);if(el) el.textContent=txt;}
  function rows(html){
    setHTML("wcai-results-body", html || '<tr><td colspan="8">No results.</td></tr>');
    const tb = document.getElementById('wcai-results-body');
    if (tb) { void tb.offsetHeight; }
    const form = document.getElementById('wcai-results-table');
    if (form) form.classList.add('wcai-loaded');
    const len = document.querySelectorAll('#wcai-results-body tr').length;
    console.log('[WCAI] rendered rows:', len);
  }
  function pages(html){setHTML("wcai-results-pagination", html || "");}
  function flash(msg,type){const el=document.getElementById("wcai-results-feedback");if(!el)return;el.style.display="block";el.className="wcai-feedback "+(type||"");el.textContent=msg||"";setTimeout(function(){el.style.display="none";},5000);}
  function dumpServerError(text){
    console.error("[WCAI] raw response:", text);
    const snippet = (text||'').slice(0, 600).replace(/</g,"&lt;").replace(/>/g,"&gt;");
    rows('<tr><td colspan="8"><div style="white-space:pre-wrap;font-family:monospace;">Server response is not JSON:\n'+snippet+'...</div></td></tr>');
    pages('');
  }
  function bindPaging(){
    document.querySelectorAll(".wcai-page-link").forEach(function(a){
      a.addEventListener("click",function(e){
        e.preventDefault();
        fetchResults({ page: this.getAttribute("data-page") });
      });
    });
  }
  function applyCounts(c){
    if(!c) return;
    if(typeof c.flagged!=="undefined") setText("wcai-count-flagged", String(c.flagged));
    if(typeof c.deleted!=="undefined") setText("wcai-count-deleted", String(c.deleted));
    if(typeof c.all!=="undefined") setText("wcai-count-all", String(c.all));
  }
  function fetchResults(extra){
    const form=document.getElementById("wcai-results-filters");
    const tableForm=document.getElementById("wcai-results-table");
    if(!form||!tableForm){return;}
    const nonce=tableForm.querySelector('input[name="wcai_results_nonce"]').value;
    const jobId=tableForm.querySelector('input[name="job_id"]').value;
    const params=new URLSearchParams(qs(form));
    params.set("action","wcai_ic_fetch_results");
    params.set("security",nonce);
    params.set("job_id",jobId);
    if(extra&&extra.page) params.set("page",extra.page);
    rows('<tr><td colspan="8">Loading…</td></tr>');
    console.log("[WCAI] fetch payload:", params.toString());
    fetch(ajaxurl,{
      method:"POST",
      headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8"},
      body:params.toString()
    })
    .then(function(r){ return r.text().then(function(t){ return { status:r.status, ok:r.ok, text:t }; }); })
    .then(function(pkt){
      console.log("[WCAI] HTTP", pkt.status, "ok:", pkt.ok);
      if(!pkt.text || pkt.text.trim().charAt(0) !== '{'){
        dumpServerError(pkt.text || '');
        flash("Server returned non-JSON (see table for snippet).","error");
        return;
      }
      let d;
      try{ d = JSON.parse(pkt.text); }catch(e){ dumpServerError(pkt.text); flash("Invalid JSON from server.","error"); return; }
      console.log("[WCAI] fetch response:", d);
      const payload = d && d.data ? d.data : null;
      if(!d || !d.success || !payload){
        flash((d && d.message) ? d.message : "Request failed","error");
        rows(''); pages('');
        return;
      }
      if (payload.debug) console.table(payload.debug);
      if (payload.counts) applyCounts(payload.counts);
      if (payload.total === 0 && payload.debug) {
        const dbg = payload.debug;
        const info =
          "job_id=" + dbg.job_id +
          " | total_for_job=" + dbg.total_for_job +
          " | total_flagged_col=" + dbg.total_flagged_col +
          " | total_status_flagged=" + dbg.total_status_flagged +
          " | total_matching=" + dbg.total_matching +
          "\nwhere: " + dbg.where_sql +
          "\nargs: " + JSON.stringify(dbg.args);
        rows('<tr><td colspan="8"><div style="white-space:pre-wrap;font-family:monospace;">No results with current filters.\n'+info+'</div></td></tr>');
        pages('');
        return;
      }
      rows(payload.rows_html);
      pages(payload.pagination_html);
      bindPaging();
    })
    .catch(function(err){
      console.error("[WCAI] fetch error:", err);
      flash("Network error","error");
      rows(''); pages('');
    });
  }
  function deleteSelected(){
    const tableForm=document.getElementById("wcai-results-table");
    const tbody=document.getElementById("wcai-results-body");
    if(!tableForm||!tbody) return;
    const nonce=tableForm.querySelector('input[name="wcai_results_nonce"]').value;
    const jobId=tableForm.querySelector('input[name="job_id"]').value;
    const ids=[...tbody.querySelectorAll('input[name="select[]"]:checked')].map(function(x){return x.value;});
    if(ids.length===0){ flash("No selection","error"); return; }
    const btn=document.getElementById("wcai-delete-selected");
    if(btn){ btn.disabled=true; btn.textContent="Deleting…"; }
    const params=new URLSearchParams();
    params.set("action","wcai_ic_delete_selected");
    params.set("security",nonce);
    params.set("job_id",jobId);
    ids.forEach(function(id){ params.append("selected[]", id); });
    fetch(ajaxurl,{
      method:"POST",
      headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8"},
      body:params.toString()
    })
    .then(function(r){ return r.json().catch(function(){ return null; }); })
    .then(function(d){
      if(!d||!d.success||!d.data){ flash("Delete failed","error"); return; }
      const s=d.data.summary||{};
      const msg="Deleted: "+(s.processed||0)+" • Trashed: "+(s.trashed||0)+" • Detached only: "+(s.detached_only||0)+(s.skipped?(" • Skipped: "+s.skipped):"");
      flash(msg,"success");
      if(d.data.counts) applyCounts(d.data.counts);
      fetchResults();
    })
    .catch(function(){ flash("Network error","error"); })
    .finally(function(){ if(btn){ btn.disabled=false; btn.textContent="Delete Selected"; } });
  }
  document.addEventListener("change",function(e){
    if(e.target && e.target.id === "wcai-job-select"){
      var v = e.target.value;
      if(v) window.location.href = v;
    }
  });
  document.addEventListener("DOMContentLoaded",function(){
    const apply=document.getElementById("wcai-apply-filters");
    if(apply){apply.addEventListener("click",function(){fetchResults();});}
    const tableForm=document.getElementById("wcai-results-table");
    if(tableForm){fetchResults();}
    document.addEventListener("click",function(e){
      if(e.target&&e.target.id==="wcai-select-all"){
        const c=e.target.checked;
        document.querySelectorAll('#wcai-results-body input[type="checkbox"][name="select[]"]').forEach(function(x){x.checked=c;});
      }
      if(e.target&&e.target.id==="wcai-delete-selected"){
        deleteSelected();
      }
    });
  });
})();
