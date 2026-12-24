{{-- Ask AI reads the page that is open (user's ask, 2026-12-24): what is on the
     screen right now — headings, figures, tables, filters, the numbers behind
     the charts, and a slide-in or pop-up open over it — as plain text, sent
     along with a question. Only for a login whose Ask AI may read pages
     (LmsScope::readsPage); the server checks that again.

     Not read: what is hidden (another tab of the page), passwords and codes,
     files, and anything marked data-ai-ignore. data-ai-say="down" gives the
     word for what the page shows only by an arrow or a colour. --}}
<script>
    (function () {
        if (window.lmsReadPage) return;

        var MAX = 24000;
        var SKIP = { SCRIPT: 1, STYLE: 1, TEMPLATE: 1, NOSCRIPT: 1, SVG: 1, IFRAME: 1, IMG: 1, VIDEO: 1, AUDIO: 1 };
        var SECRET = /pass(word|code)?|otp|pin$|secret|token|cvv|salt.?key|api.?key/i;

        function visible(el) {
            if (el.checkVisibility) return el.checkVisibility({ visibilityProperty: true });
            return el.getClientRects().length > 0;
        }

        function clean(text) {
            return String(text || '').replace(/\s+/g, ' ').trim();
        }

        function secret(el) {
            var model = '';
            Array.prototype.forEach.call(el.attributes, function (a) {
                if (/^(wire:model|x-model)/.test(a.name)) model += ' ' + a.value;
            });
            return el.type === 'password' || [el.name, el.id, el.autocomplete, model].some(function (v) {
                return clean(v).split(' ').some(function (word) { return word && SECRET.test(word); });
            });
        }

        // A field: its label and what is in it.
        function field(el) {
            if (/^(hidden|password|file|submit|button|image|reset)$/.test(el.type) || secret(el)) return '';

            var label = el.labels && el.labels[0] ? clean(el.labels[0].innerText) : '';
            label = label || clean(el.getAttribute('aria-label') || el.placeholder || el.title);

            if (el.type === 'checkbox' || el.type === 'radio') return el.checked ? '[ticked]' : '[not ticked]';

            var value = el.tagName === 'SELECT'
                ? clean(Array.prototype.map.call(el.selectedOptions, function (o) { return o.text; }).join(', '))
                : clean(el.value);

            return value ? '[' + (label && label !== value ? label + ': ' : '') + value + ']' : '';
        }

        // A chart is a picture; its numbers are in Chart.js.
        function chart(canvas) {
            var made = window.Chart && window.Chart.getChart ? window.Chart.getChart(canvas) : null;
            if (!made) return '';

            var labels = made.data.labels || [];
            return made.data.datasets.map(function (set) {
                return 'Chart' + (set.label ? ' ' + set.label : '') + ': ' + (set.data || []).map(function (v, i) {
                    return clean(labels[i]) + ' = ' + (v && typeof v === 'object' ? (v.y !== undefined ? v.y : v.x) : v);
                }).join(', ');
            }).join('\n');
        }

        // The text inside el, a new line for every block.
        function read(el, skip) {
            var out = '';

            el.childNodes.forEach(function (node) {
                if (node.nodeType === 3) { out += node.nodeValue.replace(/\s+/g, ' '); return; }
                if (node.nodeType !== 1) return;

                var tag = node.tagName.toUpperCase();
                if (SKIP[tag] || node.hasAttribute('data-ai-ignore') || (skip && skip.indexOf(node) !== -1)) return;
                if (!visible(node)) {
                    // display: contents has no box of its own, its children do.
                    if (getComputedStyle(node).display !== 'contents') return;
                }

                // A mark with no words — a status dot — says what it means in its title.
                if (!node.firstElementChild && !clean(node.textContent) && node.title && tag !== 'INPUT' && tag !== 'SELECT' && tag !== 'TEXTAREA') { out += ' ' + clean(node.title) + ' '; return; }

                if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') { out += ' ' + field(node) + ' '; return; }
                if (tag === 'CANVAS') { out += '\n' + chart(node) + '\n'; return; }
                if (tag === 'BR') { out += '\n'; return; }

                if (tag === 'TR') {
                    out += '\n' + Array.prototype.map.call(node.cells, function (cell) {
                        return visible(cell) ? clean(read(cell, skip)) : null;
                    }).filter(function (t) { return t !== null; }).join(' | ') + '\n';
                    return;
                }

                var text = read(node, skip);
                if (!clean(text)) return;
                if (/^H[1-4]$/.test(tag)) { out += '\n## ' + clean(text) + '\n'; return; }
                if (['aria-selected', 'aria-pressed'].some(function (a) { return node.getAttribute(a) === 'true'; })) text = clean(text) + ' (chosen)';
                // Said on screen by an arrow or a colour only: "down 12%".
                if (node.dataset.aiSay) text = node.dataset.aiSay + ' ' + clean(text);

                out += getComputedStyle(node).display.indexOf('inline') === 0 ? ' ' + text + ' ' : '\n' + text + '\n';
            });

            return out;
        }

        function lines(text) {
            return text.split('\n').map(clean).filter(function (l) { return l && l !== '|'; }).join('\n');
        }

        window.lmsReadPage = function () {
            try {
                var page = document.querySelector('#main-scroll .lms-slot');
                if (!page) return null;

                // What is open over the page comes first: it is what is looked at.
                var over = Array.prototype.filter.call(page.querySelectorAll('.fixed.inset-0, .fixed.inset-x-0, .lms-cover'), function (el) {
                    return visible(el) && clean(el.innerText);
                }).filter(function (el, i, all) {
                    return !all.some(function (other) { return other !== el && other.contains(el); });
                });

                var text = over.map(function (el) { return 'OPEN OVER THE PAGE:\n' + lines(read(el)); })
                    .concat((over.length ? 'THE PAGE BEHIND IT:\n' : '') + lines(read(page, over))).join('\n\n');
                var title = page.querySelector('h1');

                return {
                    title: clean((title && title.innerText) || document.title).slice(0, 150),
                    path: location.pathname.slice(0, 200),
                    text: text.slice(0, MAX),
                    cut: text.length > MAX,
                };
            } catch (e) {
                return null; // the question is still asked, without the page
            }
        };
    })();
</script>
