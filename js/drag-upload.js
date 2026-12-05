(function () {
    'use strict';

    function submitForm(form) {
        if (form.dataset.uploading === '1') return;
        form.dataset.uploading = '1';
        var button = form.querySelector('[type="submit"]');
        if (form.requestSubmit) {
            if (button && !button.disabled) form.requestSubmit(button); else form.requestSubmit();
        } else form.submit();
    }

    function initDropzones() {
        document.querySelectorAll('form.sjc-upload-form').forEach(function (form) {
            var input = form.querySelector('input[type="file"]');
            var zone = form.querySelector('.sjc-dropzone');
            if (!input || !zone) return;
            var status = zone.querySelector('.sjc-upload-status');
            function acceptFiles(files) {
                if (!files || !files.length) return;
                try {
                    var transfer = new DataTransfer();
                    transfer.items.add(files[0]);
                    input.files = transfer.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                } catch (error) {
                    if (status) status.textContent = 'Please use Choose file to select this file.';
                }
            }
            input.addEventListener('change', function () {
                if (!input.files || !input.files.length) return;
                if (status) status.textContent = 'Uploading ' + input.files[0].name + '…';
                if (form.dataset.autoUpload === '1') submitForm(form);
            });
            zone.addEventListener('dragover', function (event) { event.preventDefault(); zone.classList.add('is-dragging'); });
            zone.addEventListener('dragleave', function (event) { if (!zone.contains(event.relatedTarget)) zone.classList.remove('is-dragging'); });
            zone.addEventListener('drop', function (event) { event.preventDefault(); zone.classList.remove('is-dragging'); acceptFiles(event.dataTransfer.files); });
        });
    }

    function openLegacyPicker(formId, inputSelector, action) {
        var form = document.getElementById(formId);
        var input = form && form.querySelector(inputSelector);
        if (!form || !input) return;
        form.action = action;
        var overlay = document.getElementById('sjc-legacy-upload-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'sjc-legacy-upload-overlay';
            overlay.className = 'sjc-upload-overlay';
            overlay.innerHTML = '<div class="sjc-upload-overlay-card" role="dialog" aria-modal="true" aria-labelledby="sjc-upload-overlay-title"><button type="button" class="sjc-upload-close" aria-label="Close">×</button><h2 id="sjc-upload-overlay-title">Add a file</h2><p>Drop one file here, or choose a file. It uploads automatically.</p><button type="button" class="sjc-choose-file">Choose file</button><div class="sjc-upload-status" aria-live="polite">Ready to upload.</div></div>';
            document.body.appendChild(overlay);
            overlay.querySelector('.sjc-upload-close').addEventListener('click', function () { overlay.classList.remove('is-open'); });
            overlay.querySelector('.sjc-choose-file').addEventListener('click', function () { if (overlay._input) overlay._input.click(); });
            overlay.addEventListener('dragover', function (event) { event.preventDefault(); overlay.classList.add('is-dragging'); });
            overlay.addEventListener('dragleave', function (event) { if (event.target === overlay) overlay.classList.remove('is-dragging'); });
            overlay.addEventListener('drop', function (event) {
                event.preventDefault(); overlay.classList.remove('is-dragging');
                if (!overlay._input || !event.dataTransfer.files.length) return;
                try {
                    var transfer = new DataTransfer();
                    transfer.items.add(event.dataTransfer.files[0]);
                    overlay._input.files = transfer.files;
                    overlay._input.dispatchEvent(new Event('change', { bubbles: true }));
                } catch (error) { overlay.querySelector('.sjc-upload-status').textContent = 'Please use Choose file to select this file.'; }
            });
        }
        overlay._input = input;
        overlay.classList.add('is-open');
        input.onchange = function () {
            if (!input.files || !input.files.length) return;
            overlay.querySelector('.sjc-upload-status').textContent = 'Uploading ' + input.files[0].name + '…';
            submitForm(form);
        };
        input.click();
    }

    document.addEventListener('DOMContentLoaded', initDropzones);
    window.sjcOpenLegacyUpload = openLegacyPicker;
}());
