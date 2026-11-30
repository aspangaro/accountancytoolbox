document.addEventListener('DOMContentLoaded', function () {
  var selectAll = document.getElementById('cp-select-all');
  if (selectAll) {
    selectAll.addEventListener('change', function () {
      document.querySelectorAll('input[name="documents[]"]:not(:disabled)').forEach(function (input) {
        input.checked = selectAll.checked;
      });
    });
  }

  /* Prévisualisation d'une pièce dans une fenêtre modale, comme la prévisualisation
     de document de Dolibarr : un PDF est affiché dans une iframe occupant la quasi-
     totalité de la fenêtre, une image est affichée telle quelle. Aucune dépendance
     externe : le portail n'embarque ni jQuery ni bibliothèque distante.
     Les liens gardent leur href : sans JavaScript, la pièce s'ouvre simplement dans
     un nouvel onglet. */
  var overlay = null;

  function closePreview() {
    if (overlay) {
      overlay.parentNode.removeChild(overlay);
      overlay = null;
      document.body.classList.remove('cp-no-scroll');
    }
  }

  function openPreview(url, title, mime, downloadUrl) {
    closePreview();
    overlay = document.createElement('div');
    overlay.className = 'cp-modal';

    var box = document.createElement('div');
    box.className = 'cp-modal-box';

    var head = document.createElement('div');
    head.className = 'cp-modal-head';
    var caption = document.createElement('span');
    caption.className = 'cp-modal-title';
    caption.textContent = title;
    head.appendChild(caption);

    var actions = document.createElement('span');
    actions.className = 'cp-modal-actions';
    var openTab = document.createElement('a');
    openTab.className = 'cp-button cp-button-secondary cp-button-small';
    openTab.href = url;
    openTab.target = '_blank';
    openTab.rel = 'noopener';
    openTab.textContent = document.body.dataset.cpLabelNewtab || 'Nouvel onglet';
    actions.appendChild(openTab);
    if (downloadUrl) {
      var save = document.createElement('a');
      save.className = 'cp-button cp-button-small';
      save.href = downloadUrl;
      save.textContent = document.body.dataset.cpLabelDownload || 'Télécharger';
      actions.appendChild(save);
    }
    var close = document.createElement('button');
    close.type = 'button';
    close.className = 'cp-modal-close';
    close.setAttribute('aria-label', document.body.dataset.cpLabelClose || 'Fermer');
    close.textContent = '×';
    close.addEventListener('click', closePreview);
    actions.appendChild(close);
    head.appendChild(actions);
    box.appendChild(head);

    var body = document.createElement('div');
    body.className = 'cp-modal-body';
    if (mime && mime.indexOf('image/') === 0) {
      var img = document.createElement('img');
      img.className = 'cp-modal-image';
      img.src = url;
      img.alt = title;
      body.appendChild(img);
    } else {
      var frame = document.createElement('iframe');
      frame.className = 'cp-modal-frame';
      frame.src = url;
      frame.title = title;
      body.appendChild(frame);
    }
    box.appendChild(body);
    overlay.appendChild(box);

    overlay.addEventListener('click', function (event) {
      if (event.target === overlay) {
        closePreview();
      }
    });
    document.body.appendChild(overlay);
    document.body.classList.add('cp-no-scroll');
  }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closePreview();
    }
  });

  /* Boutons « copier » des valeurs d'API (jeton, URL, en-tête). Replis successifs :
     presse-papiers moderne, puis sélection + execCommand, puis simple sélection. */
  document.querySelectorAll('button[data-cp-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var field = document.querySelector(button.getAttribute('data-cp-copy'));
      if (!field) {
        return;
      }
      field.focus();
      field.select();
      var done = function () {
        var previous = button.textContent;
        button.textContent = document.body.dataset.cpLabelCopied || 'Copié';
        window.setTimeout(function () { button.textContent = previous; }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(field.value).then(done, function () {
          if (document.execCommand) { document.execCommand('copy'); }
          done();
        });
      } else {
        if (document.execCommand) { document.execCommand('copy'); }
        done();
      }
    });
  });

  document.querySelectorAll('a[data-cp-preview]').forEach(function (link) {
    link.addEventListener('click', function (event) {
      event.preventDefault();
      openPreview(
        link.getAttribute('href'),
        link.getAttribute('data-cp-title') || '',
        link.getAttribute('data-cp-mime') || '',
        link.getAttribute('data-cp-download') || ''
      );
    });
  });
});
