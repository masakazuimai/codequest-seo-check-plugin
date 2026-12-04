(function() {
    var btn = document.getElementById('cqseo-verify-key');
    if (!btn) return;

    var data = window.cqseoSettingsData || {};
    var i18n = data.i18n || {};

    btn.addEventListener('click', function() {
        var key = document.getElementById('cqseo_api_key').value.trim();
        var result = document.getElementById('cqseo-verify-result');

        function showResult(color, symbol, message) {
            var span = document.createElement('span');
            span.style.color = color;
            span.textContent = symbol + ' ' + message;
            result.innerHTML = '';
            result.appendChild(span);
        }

        if (!key) {
            showResult('#b91c1c', '\u2717', i18n.enterKey || 'Please enter an API key');
            return;
        }

        btn.disabled = true;
        result.textContent = i18n.verifying || 'Verifying...';

        var xhr = new XMLHttpRequest();
        xhr.open('POST', data.ajaxUrl || '');
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
            btn.disabled = false;
            try {
                var res = JSON.parse(xhr.responseText);
                if (res.success) {
                    showResult('#15803d', '\u2713', res.data.message);
                } else {
                    showResult('#b91c1c', '\u2717', (res.data && res.data.message ? res.data.message : (i18n.verifyFailed || 'Verification failed')));
                }
            } catch(e) {
                showResult('#b91c1c', '\u2717', i18n.verifyFailed || 'Verification failed');
            }
        };
        xhr.onerror = function() {
            btn.disabled = false;
            showResult('#b91c1c', '\u2717', i18n.networkError || 'Network error');
        };
        xhr.send('action=cqseo_verify_key&nonce=' + encodeURIComponent(data.nonce || '') + '&api_key=' + encodeURIComponent(key));
    });
})();

(function() {
    var section = document.querySelector('.cqseo-mcp');
    var result = document.getElementById('cqseo-mcp-copy-result');
    if (!section || !result) return;

    var data = window.cqseoSettingsData || {};
    var i18n = data.i18n || {};
    var tabs = section.querySelectorAll('[role="tab"]');

    function activateTab(selectedTab) {
        tabs.forEach(function(tab) {
            var selected = tab === selectedTab;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).hidden = !selected;
        });
        result.textContent = '';
    }

    tabs.forEach(function(tab, index) {
        tab.addEventListener('click', function() {
            activateTab(tab);
        });
        tab.addEventListener('keydown', function(event) {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;

            event.preventDefault();
            var offset = event.key === 'ArrowLeft' ? -1 : 1;
            var next = tabs[(index + offset + tabs.length) % tabs.length];
            activateTab(next);
            next.focus();
        });
    });

    function reportCopy(success) {
        result.textContent = success ? i18n.copied : i18n.copyFailed;
    }

    function copyWithTextarea(value) {
        var field = document.createElement('textarea');
        var focused = document.activeElement;
        field.className = 'cqseo-mcp-clipboard';
        field.value = value;
        field.readOnly = true;
        document.body.appendChild(field);

        var copied = false;
        try {
            field.select();
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        } finally {
            field.remove();
            if (focused) focused.focus();
        }
        reportCopy(copied);
    }

    function copy(value) {
        result.textContent = '';
        if (navigator.clipboard && window.isSecureContext) {
            try {
                navigator.clipboard.writeText(value).then(function() {
                    reportCopy(true);
                }, function() {
                    copyWithTextarea(value);
                });
                return;
            } catch (error) {
                copyWithTextarea(value);
                return;
            }
        }
        copyWithTextarea(value);
    }

    document.getElementById('cqseo-mcp-copy-key').addEventListener('click', function() {
        copy(data.mcpKey);
    });

    section.querySelectorAll('.cqseo-mcp-copy, button[data-cqseo-template]').forEach(function(button) {
        button.addEventListener('click', function() {
            var templateSource = button.classList.contains('cqseo-mcp-copy') ? button.previousElementSibling : button;
            var template = templateSource.getAttribute('data-cqseo-template');
            copy(template.replace(/__CQSEO_KEY__/g, function() {
                return JSON.stringify(data.mcpKey).slice(1, -1);
            }));
        });
    });
})();
