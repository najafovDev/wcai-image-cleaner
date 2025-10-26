(function($){
$(function(){
  var $fb = $('#wcai-scan-feedback');
  if(!$fb.length){ return; }

  function toggleScope(){
    var val = $('input[name="scope"]:checked').val();
    $('#wcai-scope-category').toggle(val==='by_category');
    $('#wcai-scope-product').toggle(val==='by_product');
  }
  $(document).on('change','input[name="scope"]',toggleScope);
  toggleScope();

  $(document).on('input','.wcai-search',function(){
    var target = $(this).attr('data-target');
    var needle = ($(this).val()||'').toLowerCase();
    var $sel = $(target);
    $sel.find('option').each(function(){
      var txt = ($(this).text()||'').toLowerCase();
      $(this).toggle(txt.indexOf(needle) !== -1);
    });
  });

  var jobId = parseInt($fb.data('job') || 0, 10);
  var logCursor = 0;
  var pollTimer = null;

  function toNumber(v, def){
    if(v===null||v===undefined||v==='') return def;
    var n = Number(v);
    return isFinite(n) ? n : def;
  }

  function setPercentText(percent, processed, total, status){
    var pctText = percent + '%';
    var countText = '(' + processed + '/' + total + ')';
    var statusText = status || '';

    var updated = false;

    // Scope all queries to feedback box
    var $pctTargets = $fb.find('.wcai-progress-text .wcai-percent, .wcai-percent, #wcai-percent, [data-role="percent"], .wcai-progress-text .wcai-pct, .wcai-pct');
    if($pctTargets.length){ $pctTargets.text(pctText); updated = true; }

    var $countTargets = $fb.find('.wcai-progress-text .wcai-count, .wcai-count, #wcai-count, [data-role="count"]');
    if($countTargets.length){ $countTargets.text(countText); updated = true; }

    var $statusTargets = $fb.find('.wcai-progress-text .wcai-status, .wcai-status, #wcai-status, [data-role="status"]');
    if($statusTargets.length){ $statusTargets.text(statusText); updated = true; }

    if(!updated){
      var $wrap = $fb.find('.wcai-progress-text');
      if($wrap.length){
        var txt = $wrap.text();
        if(/(\d{1,3})\s*%/.test(txt)){
          txt = txt.replace(/(\d{1,3})\s*%/g, pctText);
          if(/\(\s*\d+\s*\/\s*\d+\s*\)/.test(txt)){
            txt = txt.replace(/\(\s*\d+\s*\/\s*\d+\s*\)/g, countText);
          }else{
            txt += ' ' + countText;
          }
          if(/(finished|failed|canceled|queued|running)/i.test(txt)){
            txt = txt.replace(/(finished|failed|canceled|queued|running)/ig, statusText);
          }else if(statusText){
            txt += ' ' + statusText;
          }
          $wrap.text(txt);
        }else{
          $wrap.text(pctText + ' ' + countText + (statusText?' '+statusText:''));
        }
      }
    }
  }

  function appendLogs(items){
    if(!items || !items.length) return;
    var buf = '';
    for(var i=0;i<items.length;i++){
      var it = items[i] || {};
      var ts = it.time || it.created_at || '';
      var lvl = (it.level || '').toString().toUpperCase();
      var div = document.createElement('div');
      div.textContent = it.message || '';
      var msg = div.innerHTML;
      buf += '<div class="wcai-log-row"><span class="ts">['+ts+']</span> <span class="lvl '+lvl+'">'+lvl+'</span> '+msg+'</div>';
    }
    $fb.find('#wcai-log').append(buf);
  }

  function computePercent(row){
    var p = toNumber(row.percent, NaN);
    if(!isNaN(p)) return Math.max(0, Math.min(100, Math.floor(p)));
    var pp = toNumber(row.progress, NaN);
    if(!isNaN(pp)) return Math.max(0, Math.min(100, Math.floor(pp)));
    var processed = toNumber(row.processed, 0);
    var total = toNumber(row.total, 0);
    if(total>0){
      return Math.max(0, Math.min(100, Math.floor((processed/total)*100)));
    }
    return 0;
  }

  function updateProgress(row){
    var processed = toNumber(row.processed, 0);
    var total = toNumber(row.total, 0);
    var status = (row.status || '').toString();
    var pct = computePercent(row);

    var $bar = $fb.find('.wcai-progress-bar');
    $bar.css('width', pct + '%').attr('aria-valuenow', pct);
    $fb.find('.wcai-progress').attr('aria-busy', (status!=='finished' && status!=='failed' && status!=='canceled') ? 'true':'false');

    setPercentText(pct, processed, total, status);

    if(status === 'finished' || status === 'failed' || status === 'canceled'){
      if(pollTimer){ clearInterval(pollTimer); pollTimer = null; }
      $fb.find('.wcai-done').show();
    }
  }

  function poll(){
    if(!jobId) return;
    $.get(ajaxurl, { action: 'wcai_ic_job_status', job_id: jobId }, function(r){
      if(r && r.success && r.data){
        updateProgress(r.data);
      }
    });

    $.get(ajaxurl, { action: 'wcai_ic_job_logs', job_id: jobId, cursor: logCursor }, function(r){
      if(r && r.success && r.data){
        appendLogs(r.data.items || []);
        if(typeof r.data.cursor === 'number'){ logCursor = r.data.cursor; }
      }
    });
  }

  $fb.show();
  poll();
  pollTimer = setInterval(poll, 3000);
});
})(jQuery);
