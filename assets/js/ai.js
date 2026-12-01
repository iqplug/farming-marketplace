document.addEventListener('DOMContentLoaded', function(){
  function resolveApiUrl(){
    var base = (typeof SITE_URL !== 'undefined' && SITE_URL)
      ? SITE_URL
      : (document.querySelector('meta[name="site-url"]') ? document.querySelector('meta[name="site-url"]').getAttribute('content') : '');
    return base ? (base.replace(/\/+$/, '') + '/api/ai.php') : 'api/ai.php';
  }

  function postAction(action, data){
    data = data || {};
    data.action = action;
    var fd = new FormData();
    for(var k in data) {
      if (data[k] !== undefined && data[k] !== null) {
        fd.append(k, data[k]);
      }
    }
    var csrf = document.querySelector('input[name="csrf_token"]');
    if (csrf) {
      fd.append('csrf_token', csrf.value);
    }
    return fetch(resolveApiUrl(), { method:'POST', body: fd }).then(function(response){
      return response.json();
    });
  }

  var genBtns = Array.from(document.querySelectorAll('[data-ai-action]'));
  var listingForm = document.querySelector('#ai-listing-form');
  var toolName = document.querySelector('#ai-tool-name');
  var toolDesc = document.querySelector('#ai-tool-description');

  function setActiveButton(active){
    genBtns.forEach(function(btn){
      btn.classList.remove('active');
      btn.style.boxShadow = '';
      btn.style.borderColor = '';
    });
    if (active) {
      active.classList.add('active');
      active.style.boxShadow = '0 0 0 1px #22c55e';
      active.style.borderColor = '#22c55e';
    }
  }

  function updateToolPanel(button){
    if (!toolName && !toolDesc) return;
    var label = button ? button.textContent.trim() : 'Select an AI tool to get started.';
    var desc = button ? button.getAttribute('data-ai-desc') : 'Choose a tool to see helpful guidance and generate output.';
    if (toolName) toolName.textContent = label;
    if (toolDesc) toolDesc.textContent = desc || 'Choose a tool to see helpful guidance and generate output.';
  }

  function setListingFormVisible(visible){
    if (!listingForm) return;
    listingForm.style.display = visible ? 'grid' : 'none';
  }

  genBtns.forEach(function(button){
    button.addEventListener('click', function(e){
      e.preventDefault();
      var action = button.getAttribute('data-ai-action');
      var target = document.querySelector(button.getAttribute('data-target'));
      if (!target) return;

      setActiveButton(button);
      updateToolPanel(button);
      setListingFormVisible(action === 'generate_listing');
      target.textContent = 'Thinking...';

      var payload = {};
      if (action === 'generate_listing' && listingForm) {
        payload = Object.fromEntries(new FormData(listingForm));
      }
      if (action === 'market_brief' && typeof window.IQPMarketData !== 'undefined') {
        payload.market = JSON.stringify(window.IQPMarketData);
      }

      postAction(action, payload).then(function(res){
        if (res.error) {
          target.textContent = 'Error: ' + res.error;
        } else {
          target.textContent = res.text || 'No response';
        }
      }).catch(function(){
        target.textContent = 'Request failed';
      });
    });
  });
});
