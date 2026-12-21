/*
 * Calls in Messages: voice, video, and the screen — yours or theirs.
 *
 * On every page of the panels that chat (partials/chat-call.blade.php), so a
 * call rings wherever the person is. The two browsers talk to each other
 * directly (WebRTC); App\Http\Controllers\Chat\CallController only rings and
 * passes on the few messages they need to find each other.
 *
 * What is worth knowing before changing it:
 *
 *  - The panel's pages are whole page loads, which would end a call (and a
 *    shared screen can only be started again by a click). So while a call is on,
 *    the next page opens in a frame that covers the window (section 7) and the
 *    call stays in the page around it. A page inside that frame uses the
 *    outer page's window.lmsCall.
 *
 *  - Three lines are set up at the start and never again: voice, camera,
 *    screen. Turning a camera on or sharing a screen only puts a picture on a
 *    line that is already there, so the two never have to agree anew.
 *
 *  - The caller makes the offer. Each page has an id of its own (`sid`): when a
 *    side reloads, it says hello with a new one and both start afresh.
 *
 *  - A browser never lets a page take the screen by itself: after "Yes" the
 *    browser asks which screen to share. That cannot be skipped, and the other
 *    side can look but not click.
 *
 * window.lmsCall.start(conversationId, 'audio' | 'video', person)
 */
(function () {
    'use strict';
    if (window.lmsCall) return;

    // A page inside the call's frame: the call is in the page around it.
    try {
        if (window.parent !== window && window.parent.lmsCall) {
            window.lmsCall = window.parent.lmsCall;
            return;
        }
    } catch (e) {}

    var CFG = window.__lmsCallCfg;
    if (!CFG) return;

    var KEY  = 'lms-call:' + CFG.as;          // this tab's call, to come back to after a reload
    var said = 0;                             // how many words this page has sent, so each has a place in the order
    var sid  = Math.random().toString(36).slice(2, 12);
    var csrf = CFG.csrf;
    var S    = fresh();

    function fresh() {
        return {
            phase: 'idle',                    // idle | incoming | calling | connecting | live | over
            call: null, person: null, kind: 'audio',
            after: 0,                         // the last message of theirs we have read
            peer: null,                       // their page's id
            pc: null, dc: null, tx: null, waiting: [],
            local: { mic: null, cam: null, screen: null }, micOn: true,
            remote: { mic: null, cam: null, screen: null },
            them: { mic: true, cam: false, screen: false, canShare: true },
            asking: 0, asked: false, note: '', size: 'mini', back: false,
            liveAt: 0, wasLive: false, lostTimer: 0, joinTimer: 0, overTimer: 0, busy: false,
        };
    }

    // ═══ 1. The server ═════════════════════════════════════════════════════

    function api(method, path, body) {
        var url = CFG.base + path + (path.indexOf('?') < 0 ? '?' : '&') + 'as=' + CFG.as;
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf };
        if (CFG.mount) headers['X-SuperLMS-Window'] = CFG.mount;
        if (body) headers['Content-Type'] = 'application/json';

        return fetch(url, {
            method: method, credentials: 'same-origin', cache: 'no-store', headers: headers,
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (r) {
            return r.json().catch(function () { return null; }).then(function (data) {
                if (data && data.token) csrf = data.token;
                if (r.ok && data) return data;
                var e = new Error((data && data.message) || 'Something went wrong. Please try again.');
                e.status = r.status;
                throw e;
            });
        });
    }

    // Timers of a page in the background are held back to once a minute; a
    // worker's are not, and a call must ring there too.
    var later = (function () {
        var fns = {}, n = 0, worker = null;
        try {
            worker = new Worker(URL.createObjectURL(new Blob(
                ['onmessage=function(e){setTimeout(function(){postMessage(e.data[0])},e.data[1])}'], { type: 'text/javascript' })));
            worker.onmessage = function (e) { var f = fns[e.data]; delete fns[e.data]; if (f) f(); };
        } catch (e) { worker = null; }
        return function (fn, ms) {
            if (!worker) { setTimeout(fn, ms); return; }
            fns[++n] = fn;
            worker.postMessage([n, ms]);
        };
    })();

    var round = 0;                            // only the newest round of asking goes on
    function askAgain(now) {
        var mine = ++round;
        var wait = now ? 0 : { idle: 4000, incoming: 2000, calling: 1200, connecting: 400, live: 3000, over: 1500 }[S.phase];
        later(function () { if (mine === round) poll(mine); }, wait);
    }

    function poll(mine) {
        var id = S.call && S.phase !== 'incoming' && S.phase !== 'over' ? S.call.id : 0;
        api('GET', '/poll' + (id ? '?call=' + id + '&after=' + S.after : '')).then(function (d) {
            if (mine !== round) return;
            if (id) { if (S.call && S.call.id === id) onCall(d); } else { onIdle(d.call); }
        }).catch(function (e) {
            // Signed out: a call cannot go on without its account.
            if (mine === round && (e.status === 401 || e.status === 403) && inCall()) over('Signed out');
        }).then(function () { if (mine === round) askAgain(); });
    }

    function inCall() { return S.phase === 'calling' || S.phase === 'connecting' || S.phase === 'live'; }

    function onIdle(call) {
        if (inCall() || S.phase === 'over') return;
        if (call && call.status === 'ringing') {
            if (S.phase === 'incoming' && S.call.id === call.id) return;
            S = fresh();
            S.phase = 'incoming'; S.call = call; S.person = call.person; S.kind = call.kind;
            ringStart(true);
            nudge(call);
            draw();
        } else if (S.phase === 'incoming') {  // they gave up, or it was answered in another tab
            ringStop();
            S = fresh();
            draw();
        }
    }

    function onCall(d) {
        var c = d.call;
        if (!c) { over('Call ended'); return; }
        S.call = c;
        if (c.status === 'ringing') { draw(); return; }
        if (c.status === 'active') {
            if (S.phase === 'calling') join();
            (d.signals || []).forEach(function (s) {
                S.after = Math.max(S.after, s.id);
                queue(s.type, s.data || {});
            });
            return;
        }
        over(c.status === 'declined' ? 'Call declined'
            : c.status === 'busy' ? 'On another call'
            : c.status === 'missed' ? 'No answer' : 'Call ended');
    }

    // ═══ 2. Starting, answering, ending ════════════════════════════════════

    function start(conversationId, kind, person) {
        if (S.phase === 'over') { clearTimeout(S.overTimer); S = fresh(); }
        if (S.phase !== 'idle') { toast('error', S.phase === 'incoming' ? 'A call is coming in for you.' : 'You are already on a call.'); return; }
        if (!usable()) return;

        S.phase = 'calling'; S.kind = kind === 'video' ? 'video' : 'audio';
        S.person = person || { name: '', role: '' };
        S.size = S.kind === 'video' ? 'full' : 'mini';
        S.note = 'Calling…';
        round++;                              // no idle answer may land on this
        draw();
        openMedia(S);

        var mine = S;
        api('POST', '', { conversation_id: conversationId, kind: S.kind }).then(function (d) {
            if (S !== mine) { api('POST', '/' + d.call.id + '/end').catch(noop); return; }   // hung up already
            S.call = d.call; S.person = d.call.person;
            if (d.call.status === 'busy') { over('On another call'); return; }
            remember(d.call.id);
            ringStart(false);
            draw();
            askAgain(true);
        }).catch(function (e) {
            if (S !== mine) return;
            toast('error', e.message);
            reset();
        });
    }

    function accept() {
        if (S.phase !== 'incoming' || S.busy) return;
        if (!usable()) return;
        ringStop();
        S.busy = true;
        round++;                              // nor on this: "no longer ringing" is our own yes
        draw();
        var mine = S;
        api('POST', '/' + S.call.id + '/accept').then(function (d) {
            if (S !== mine) return;
            S.busy = false;
            S.call = d.call;
            S.size = S.kind === 'video' ? 'full' : 'mini';
            remember(d.call.id);
            openMedia(S);
            join();
            askAgain(true);
        }).catch(function (e) {
            if (S !== mine) return;
            toast('error', e.message);
            reset();
        });
    }

    function decline() {
        if (S.phase !== 'incoming') return;
        api('POST', '/' + S.call.id + '/decline').catch(noop);
        reset();
    }

    function hangUp() {
        if (!inCall()) return;
        if (S.call) {
            if (S.dc && S.dc.readyState === 'open') tell('bye');
            api('POST', '/' + S.call.id + '/end').catch(noop);
        }
        over('Call ended');
    }

    /** The call is over: let go of everything, say why for a moment, then go. */
    function over(why) {
        if (S.phase === 'over' || S.phase === 'idle') return;
        var was = S;
        ringStop();
        letGo(was);
        forget();
        beep(330);
        S = fresh();
        S.phase = 'over'; S.person = was.person; S.kind = was.kind; S.note = why; S.size = 'mini';
        S.overTimer = setTimeout(reset, 2600);
        draw();
        askAgain();
    }

    function reset() {
        clearTimeout(S.overTimer);
        ringStop();
        letGo(S);
        forget();
        S = fresh();
        draw();
        askAgain();
    }

    function letGo(s) {
        clearTimeout(s.lostTimer); clearTimeout(s.joinTimer); clearTimeout(s.asking);
        closePeer(s);
        ['mic', 'cam', 'screen'].forEach(function (k) {
            if (s.local[k]) { s.local[k].onended = null; s.local[k].stop(); s.local[k] = null; }
        });
    }

    function remember(id) { try { sessionStorage.setItem(KEY, String(id)); } catch (e) {} }
    function forget() { try { sessionStorage.removeItem(KEY); } catch (e) {} }

    /** Calls need a browser that can, on a secure page. */
    function usable() {
        if (window.RTCPeerConnection && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) return true;
        toast('error', 'This browser cannot make calls. Please use the latest Chrome or Edge.');
        return false;
    }

    // ═══ 3. Microphone, camera, screen ═════════════════════════════════════

    var MIC = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
    var CAM = { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' };

    /** Voice (and picture) when the call starts. The call goes on without either. */
    function openMedia(s) {
        var both = s.kind === 'video' ? get({ audio: MIC, video: CAM }) : Promise.reject(new Error('voice only'));
        both.catch(function () {
            // One of the two missing or refused must not take the other with it.
            return get({ audio: MIC }).catch(function (e) {
                if (alive(s)) toast('error', 'They cannot hear you: ' + whyNot(e, 'microphone'));
                return null;
            });
        }).then(function (stream) {
            if (!alive(s)) { stopAll(stream); return; }
            (stream ? stream.getTracks() : []).forEach(function (t) { put(t.kind === 'audio' ? 'mic' : 'cam', t); });
            if (s.kind === 'video' && !s.local.cam) toast('error', 'They cannot see you: the camera could not be opened.');
            changed();
        });
    }

    function get(what) { return navigator.mediaDevices.getUserMedia(what); }
    function stopAll(stream) { if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); }
    function alive(s) { return S === s && inCall(); }

    function whyNot(e, what) {
        var n = e && e.name;
        if (n === 'NotAllowedError' || n === 'SecurityError') return 'allow the ' + what + ' for this site in the browser.';
        if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'no ' + what + ' was found on this computer.';
        if (n === 'NotReadableError' || n === 'AbortError') return 'the ' + what + ' is being used by another app.';
        return 'the ' + what + ' could not be opened.';
    }

    /** Put a track (or nothing) on its line. */
    function put(line, track) {
        var old = S.local[line];
        if (old && old !== track) { old.onended = null; old.stop(); }
        S.local[line] = track;
        if (track) {
            if (line === 'mic') track.enabled = S.micOn;
            if (line === 'screen') { try { track.contentHint = 'detail'; } catch (e) {} }
            track.onended = function () {     // unplugged, or "Stop sharing" on the browser's own bar
                if (S.local[line] !== track) return;
                put(line, null);
                changed();
            };
        }
        load(line);
    }

    function load(line) {
        if (!S.tx || !S.tx[line]) return;
        var sender = S.tx[line].sender;
        sender.replaceTrack(S.local[line]).then(function () {
            if (line !== 'screen' || !S.local.screen) return;
            var p = sender.getParameters();   // small letters must stay readable
            if (!p.encodings || !p.encodings.length) return;
            p.encodings[0].maxBitrate = 3500000;
            p.degradationPreference = 'maintain-resolution';
            return sender.setParameters(p);
        }).catch(noop);
    }

    function toggleMic() {
        if (!inCall()) return;
        if (S.local.mic) {
            S.micOn = !S.micOn;
            S.local.mic.enabled = S.micOn;
            changed();
            return;
        }
        var s = S;
        s.micOn = true;
        get({ audio: MIC }).then(function (stream) {
            if (!alive(s)) { stopAll(stream); return; }
            put('mic', stream.getAudioTracks()[0]);
            changed();
        }).catch(function (e) { toast('error', 'Microphone: ' + whyNot(e, 'microphone')); });
    }

    function toggleCam() {
        if (!inCall()) return;
        if (S.local.cam) { put('cam', null); changed(); return; }
        var s = S;
        get({ video: CAM }).then(function (stream) {
            if (!alive(s)) { stopAll(stream); return; }
            put('cam', stream.getVideoTracks()[0]);
            changed();
        }).catch(function (e) { toast('error', 'Camera: ' + whyNot(e, 'camera')); });
    }

    function canShare() { return !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia); }

    /** Share this screen. Must come straight from a click: the browser then asks which screen. */
    function shareScreen(fromAsk) {
        if (!inCall()) return;
        if (!canShare()) {
            toast('error', 'This device cannot share its screen. Please use a computer.');
            if (fromAsk) tell('screen-no', { why: 'cannot' });
            return;
        }
        var s = S;
        navigator.mediaDevices.getDisplayMedia({
            video: { displaySurface: 'monitor', width: { max: 1920 }, height: { max: 1200 }, frameRate: { ideal: 15, max: 30 } },
            audio: false,
            monitorTypeSurfaces: 'include', selfBrowserSurface: 'include', surfaceSwitching: 'include',
        }).then(function (stream) {
            if (!alive(s)) { stopAll(stream); return; }
            put('screen', stream.getVideoTracks()[0]);
            S.size = 'mini';                  // out of the way of what is being shown
            changed();
        }).catch(function (e) {
            if (!alive(s)) return;
            if (fromAsk) tell('screen-no', { why: 'cancelled' });
            if (!e || e.name !== 'NotAllowedError') toast('error', 'The screen could not be shared. Please try again.');
        });
    }

    function stopScreen() { if (S.local.screen) { put('screen', null); changed(); } }

    /** "Show me your screen": they get a Yes / No on their screen. */
    function askScreen() {
        if (S.phase !== 'live') return;
        if (S.asking) { clearTimeout(S.asking); S.asking = 0; tell('ask-off'); draw(); return; }
        if (!S.them.canShare) { toast('error', first() + ' is on a device that cannot share its screen.'); return; }
        tell('ask');
        S.asking = setTimeout(function () {
            S.asking = 0;
            tell('ask-off');
            toast('error', first() + ' did not answer. You can ask again.');
            draw();
        }, 60000);
        draw();
    }

    function answerAsk(yes) {
        if (!S.asked) return;
        S.asked = false;
        ringStop();
        draw();
        if (yes) shareScreen(true); else tell('screen-no', { why: 'no' });
    }

    // ═══ 4. Between the two browsers ═══════════════════════════════════════

    function signal(type, data) {
        if (!S.call) return Promise.resolve();
        data = data || {};
        data.from = sid;
        // As one string: the server trims the texts of a request, and a session
        // description without its last line break is not one any more.
        return api('POST', '/' + S.call.id + '/signal', { type: type, payload: JSON.stringify(data) }).catch(noop);
    }

    /** A word to the other page: straight over when the line is open, else by the server. */
    function tell(what, data) {
        var m = Object.assign({ what: what, n: ++said }, data || {});
        if (S.dc && S.dc.readyState === 'open') { try { S.dc.send(JSON.stringify(m)); return; } catch (e) {} }
        if (S.peer) signal('msg', Object.assign({ to: S.peer }, m));
    }

    function changed() {
        tell('state', { mic: !!(S.local.mic && S.micOn), cam: !!S.local.cam, screen: !!S.local.screen, canShare: canShare() });
        draw();
    }

    function join() {
        ringStop();
        S.phase = 'connecting';
        S.note = 'Connecting…';
        var s = S;
        clearTimeout(s.joinTimer);
        s.joinTimer = setTimeout(function () {
            if (S !== s || s.phase !== 'connecting') return;
            toast('error', 'The call could not connect: one of the two networks does not allow it. Try another network, such as mobile data.');
            hangUp();
        }, 40000);
        signal('hello');
        draw();
    }

    // One thing at a time: an answer must not be read while an offer is still being made.
    var chain = Promise.resolve();
    function queue(type, d) {
        var s = S;
        chain = chain.then(function () { return S === s && inCall() ? hear(type, d) : null; })
            .catch(function (e) { console.warn('call:', type, e); });
    }

    function hear(type, d) {
        if (d.to && d.to !== sid) return;     // meant for a page of ours that is gone

        if (type === 'hello') {
            if (d.from === S.peer) return;
            var again = !!S.peer;
            S.peer = d.from;
            if (again) { closePeer(S); S.phase = 'connecting'; S.note = 'Reconnecting…'; draw(); }
            if (S.call.mine) return offer(false);
            return signal('hello');
        }
        if (type === 'offer') {
            if (d.from !== S.peer) { closePeer(S); S.peer = d.from; }
            return answer(d);
        }
        if (d.from !== S.peer || !S.pc) return;
        if (type === 'answer') return S.pc.signalingState === 'have-local-offer'
            ? S.pc.setRemoteDescription(d.sdp).then(flush) : null;
        if (type === 'ice') { S.waiting = S.waiting.concat(d.list || []); return flush(); }
        if (type === 'restart') return S.call.mine && S.pc.signalingState === 'stable' ? offer(true) : null;
        if (type === 'msg') heard(d);
    }

    function flush() {
        if (!S.pc || !S.pc.remoteDescription) return;
        var list = S.waiting, pc = S.pc;
        S.waiting = [];
        return Promise.all(list.map(function (c) { return pc.addIceCandidate(c).catch(noop); }));
    }

    var LINES = ['mic', 'cam', 'screen'];

    function makePeer() {
        closePeer(S);
        var s = S, pc = s.pc = new RTCPeerConnection({ iceServers: s.call.ice || [], bundlePolicy: 'max-bundle' });
        var out = [], timer = 0;

        pc.onicecandidate = function (e) {
            if (!e.candidate || s.pc !== pc) return;
            out.push(e.candidate.toJSON());
            clearTimeout(timer);              // a few at a time, not a request each
            timer = setTimeout(function () { if (s.pc === pc && S === s) signal('ice', { to: s.peer, list: out.splice(0) }); }, 150);
        };
        pc.ontrack = function (e) {
            var line = LINES[pc.getTransceivers().indexOf(e.transceiver)];
            if (line && s.pc === pc) { s.remote[line] = new MediaStream([e.track]); draw(); }
        };
        pc.ondatachannel = function (e) { channel(e.channel); };
        pc.onconnectionstatechange = function () { if (S === s && s.pc === pc) line(pc.connectionState); };
        return pc;
    }

    function closePeer(s) {
        if (s.dc) { s.dc.onopen = s.dc.onmessage = null; try { s.dc.close(); } catch (e) {} }
        if (s.pc) {
            s.pc.onicecandidate = s.pc.ontrack = s.pc.ondatachannel = s.pc.onconnectionstatechange = null;
            try { s.pc.close(); } catch (e) {}
        }
        s.pc = s.dc = s.tx = null;
        s.waiting = [];
        s.remote = { mic: null, cam: null, screen: null };
    }

    function channel(dc) {
        S.dc = dc;
        dc.onopen = function () { changed(); };
        dc.onmessage = function (e) { var m; try { m = JSON.parse(e.data); } catch (x) { return; } heard(m); };
    }

    function offer(restart) {
        var pc = S.pc;
        if (!restart || !pc) {
            pc = makePeer();
            S.tx = {
                mic: pc.addTransceiver('audio', { direction: 'sendrecv' }),
                cam: pc.addTransceiver('video', { direction: 'sendrecv' }),
                screen: pc.addTransceiver('video', { direction: 'sendrecv' }),
            };
            channel(pc.createDataChannel('lms'));
            LINES.forEach(load);
        }
        return pc.createOffer(restart ? { iceRestart: true } : undefined)
            .then(function (o) { return pc.setLocalDescription(o); })
            .then(function () { return signal('offer', { to: S.peer, sdp: pc.localDescription.toJSON() }); });
    }

    function answer(d) {
        var pc = S.pc || makePeer();
        return pc.setRemoteDescription(d.sdp).then(function () {
            var t = pc.getTransceivers();
            S.tx = { mic: t[0], cam: t[1], screen: t[2] };
            t.forEach(function (x) { x.direction = 'sendrecv'; });
            LINES.forEach(load);
            return pc.createAnswer();
        }).then(function (a) { return pc.setLocalDescription(a); })
            .then(function () { return signal('answer', { to: S.peer, sdp: pc.localDescription.toJSON() }); })
            .then(flush);
    }

    /** The line between the two came up, faltered or dropped. */
    function line(state) {
        if (state === 'connected') {
            clearTimeout(S.lostTimer); S.lostTimer = 0;
            clearTimeout(S.joinTimer);
            if (!S.wasLive) beep(660);
            S.phase = 'live'; S.wasLive = true; S.note = '';
            // From the moment they hear each other; a page that came back goes on counting.
            if (!S.liveAt) S.liveAt = Date.now() - (S.back ? S.call.seconds || 0 : 0) * 1000;
            changed();
        } else if (state === 'disconnected' || state === 'failed') {
            S.note = 'Reconnecting…';
            if (state === 'failed') { if (S.call.mine) queueRestart(); else signal('restart', { to: S.peer }); }
            if (!S.lostTimer) {
                var s = S;
                s.lostTimer = setTimeout(function () { if (S === s) { toast('error', 'The connection was lost.'); hangUp(); } }, 30000);
            }
            draw();
        }
    }

    function queueRestart() {
        var s = S;
        chain = chain.then(function () { return S === s && s.pc && s.pc.signalingState === 'stable' ? offer(true) : null; }).catch(noop);
    }

    /** What the other page said. */
    function heard(m) {
        if (m.what === 'state') {
            // One sent by the server while the line was still coming up can get here
            // after a newer one that came straight over: the newer one stands.
            if (S.toldBy === S.peer && m.n < S.toldAt) return;
            S.toldBy = S.peer; S.toldAt = m.n;
            var showed = S.them.screen;
            S.them = { mic: !!m.mic, cam: !!m.cam, screen: !!m.screen, canShare: m.canShare !== false };
            if (S.them.screen && !showed) {
                clearTimeout(S.asking); S.asking = 0;
                S.size = 'full';
            } else if (!S.them.screen && showed) {
                toast('info', first() + ' stopped sharing their screen.');
                if (S.kind === 'audio' && !S.them.cam) S.size = 'mini';
            }
        } else if (m.what === 'ask') {
            if (S.local.screen) { changed(); return; }
            S.asked = true;
            leaveFull();                      // the question is drawn over the page
            ringOnce();
            nudge(null);
        } else if (m.what === 'ask-off') {
            S.asked = false;
            ringStop();
        } else if (m.what === 'screen-no') {
            if (S.asking) {
                clearTimeout(S.asking); S.asking = 0;
                toast('error', m.why === 'cannot' ? first() + ' is on a device that cannot share its screen.'
                    : m.why === 'cancelled' ? first() + ' said yes but did not pick a screen. You can ask again.'
                    : first() + ' said no to sharing their screen.');
            }
        } else if (m.what === 'bye') {
            over('Call ended');
            return;
        }
        draw();
    }

    function first() { return (S.person && S.person.name) || 'The other person'; }

    // ═══ 5. Sounds, and a word outside the page ════════════════════════════

    var audio = null, ringer = 0, title = null, notice = null;

    function ctx() {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume();
        } catch (e) { audio = null; }
        return audio;
    }
    // A page may only make a sound once the person has used it.
    ['pointerdown', 'keydown'].forEach(function (ev) {
        window.addEventListener(ev, function () { ctx(); }, { capture: true, passive: true, once: true });
        window.addEventListener(ev, function () {   // a voice held back after a reload
            var v = ui && ui.v.voice;
            if (v && v.srcObject && v.paused) v.play().catch(noop);
        }, { capture: true, passive: true });
    });

    function tone(freq, at, len, vol) {
        var a = audio;
        if (!a || a.state !== 'running') return;
        var o = a.createOscillator(), g = a.createGain(), t = a.currentTime + at;
        o.type = 'sine'; o.frequency.value = freq;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(vol, t + 0.03);
        g.gain.setValueAtTime(vol, t + len - 0.06);
        g.gain.exponentialRampToValueAtTime(0.0001, t + len);
        o.connect(g); g.connect(a.destination);
        o.start(t); o.stop(t + len + 0.02);
    }
    function beep(freq) { if (ctx()) tone(freq, 0, 0.18, 0.12); }
    function ringOnce() { if (ctx()) [[784, 0], [988, 0.18], [1175, 0.36]].forEach(function (n) { tone(n[0], n[1], 0.2, 0.18); }); }

    function ringStart(incoming) {
        ringStop();
        var play = function () {
            if (!ctx()) return;
            if (incoming) [[784, 0], [988, 0.2], [1175, 0.4], [988, 0.6], [784, 1.0], [988, 1.2], [1175, 1.4]].forEach(function (n) { tone(n[0], n[1], 0.22, 0.2); });
            else { tone(425, 0, 0.9, 0.05); }
        };
        play();
        ringer = setInterval(play, 3000);
    }
    function ringStop() {
        clearInterval(ringer); ringer = 0;
        if (title !== null) { document.title = title; title = null; }
        if (notice) { try { notice.close(); } catch (e) {} notice = null; }
    }

    /** They may be in another window: the tab's name, and a notification where allowed. */
    function nudge(call) {
        var words = call ? first() + ' is calling…' : first() + ' asks to see your screen';
        if (title === null) title = document.title;
        document.title = words;
        try {
            if (document.hidden && window.Notification && Notification.permission === 'granted') {
                notice = new Notification(words, { body: 'Open SuperLMS to answer.', tag: 'lms-call' });
                notice.onclick = function () { window.focus(); };
            }
        } catch (e) {}
    }

    function toast(type, message) { if (window.lmsToast) window.lmsToast({ type: type, message: message }); }
    function noop() {}

    // ═══ 6. What is on the screen ══════════════════════════════════════════

    var P = {
        phone: '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        cam: '<rect x="2" y="6" width="14" height="12" rx="2.5"/><path d="m16 10.5 5.2-3a.5.5 0 0 1 .8.4v8.2a.5.5 0 0 1-.8.4l-5.2-3"/>',
        mic: '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4"/>',
        screen: '<rect x="2" y="3.5" width="20" height="13.5" rx="2.5"/><path d="M8 21h8M12 17v4M12 13V7.5m0 0L9.5 10M12 7.5l2.5 2.5"/>',
        eye: '<rect x="2" y="3.5" width="20" height="13.5" rx="2.5"/><path d="M8 21h8M12 17v4"/><path d="M6.5 10.2s2-3 5.5-3 5.5 3 5.5 3-2 3-5.5 3-5.5-3-5.5-3z"/><circle cx="12" cy="10.2" r=".9"/>',
        off: '<path d="M3 3l18 18"/>',
        max: '<path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3"/>',
        min: '<path d="M4 14h6v6M20 10h-6V4M14 10l7-7M10 14l-7 7"/>',
    };
    function svg(name, off) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            + P[name] + (off ? P.off : '') + '</svg>';
    }

    var ui = null;

    function build() {
        if (ui) return;
        var root = document.createElement('div');
        root.id = 'lms-call';
        root.innerHTML =
            '<section class="lc-win" role="dialog" aria-label="Call" hidden>'
          +   '<header class="lc-head"><span class="lc-av" data-av></span><div class="lc-who"><b data-name></b><small data-status></small></div>'
          +     '<button type="button" class="lc-ico" data-do="full" title="Full screen">' + svg('max') + '</button>'
          +     '<button type="button" class="lc-ico" data-do="size"></button></header>'
          +   '<div class="lc-stage">'
          +     '<video class="lc-main" data-v="main" autoplay playsinline muted></video>'
          +     '<div class="lc-face"><span class="lc-av big" data-av></span><b data-name></b><small data-status></small></div>'
          +     '<div class="lc-small"><video data-v="side" autoplay playsinline muted></video><video data-v="self" class="is-me" autoplay playsinline muted></video></div>'
          +     '<div class="lc-tags"><span class="lc-tag" data-tag="screen"></span><span class="lc-tag" data-tag="mute">' + svg('mic', true) + '<i></i></span></div>'
          +   '</div>'
          +   '<div class="lc-share"><i></i><span></span><button type="button" data-do="stop">Stop</button></div>'
          +   '<footer class="lc-bar">'
          +     '<button type="button" class="lc-btn" data-do="mic"><i></i><span></span></button>'
          +     '<button type="button" class="lc-btn" data-do="cam"><i></i><span></span></button>'
          +     '<button type="button" class="lc-btn" data-do="share"><i></i><span></span></button>'
          +     '<button type="button" class="lc-btn" data-do="ask"><i></i><span></span></button>'
          +     '<button type="button" class="lc-btn is-end" data-do="end"><i>' + svg('phone') + '</i><span>End</span></button>'
          +   '</footer>'
          +   '<audio data-v="voice" autoplay></audio>'
          + '</section>'
          + '<section class="lc-ring" role="alertdialog" aria-label="Incoming call" hidden>'
          +   '<span class="lc-av big" data-av></span><div class="lc-who"><b data-name></b><small data-role></small><em data-kind></em></div>'
          +   '<div class="lc-ans"><button type="button" class="is-no" data-do="decline" title="Decline">' + svg('phone') + '<span>Decline</span></button>'
          +   '<button type="button" class="is-yes" data-do="accept" title="Accept"><u></u><span>Accept</span></button></div>'
          + '</section>'
          + '<div class="lc-shade" hidden><div class="lc-card" role="alertdialog" aria-label="Share your screen?">'
          +   '<div class="lc-stage2"><div class="lc-panel"><span class="lc-av" data-av></span><h3></h3><p></p></div></div>'
          +   '<div class="lc-btns"><button type="button" data-do="no">No</button><button type="button" class="is-yes" data-do="yes">Yes, share</button></div>'
          + '</div></div>';
        document.body.appendChild(root);

        ui = {
            root: root, win: root.querySelector('.lc-win'), ring: root.querySelector('.lc-ring'), shade: root.querySelector('.lc-shade'),
            v: {}, b: {}, sig: '',
        };
        root.querySelectorAll('[data-v]').forEach(function (el) { ui.v[el.dataset.v] = el; });
        root.querySelectorAll('[data-do]').forEach(function (el) { ui.b[el.dataset.do] = el; });
        root.addEventListener('click', function (e) {
            var b = e.target.closest('[data-do]');
            if (!b || b.disabled) return;
            ({
                mic: toggleMic, cam: toggleCam, ask: askScreen, end: hangUp, stop: stopScreen,
                share: function () { S.local.screen ? stopScreen() : shareScreen(false); },
                accept: accept, decline: decline,
                yes: function () { answerAsk(true); }, no: function () { answerAsk(false); },
                size: function () { S.size = S.size === 'full' ? 'mini' : 'full'; leaveFull(); draw(); },
                full: function () { document.fullscreenElement ? leaveFull() : ui.win.requestFullscreen && ui.win.requestFullscreen().catch(noop); },
            })[b.dataset.do]();
        });
        drag(root.querySelector('.lc-head'));
    }

    function leaveFull() { if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(noop); }

    function face(p) {
        var span = document.createElement('span');
        span.textContent = ((p.name || '?').trim().charAt(0) || '?').toUpperCase();
        var bits = [span];
        if (p.image) {
            var img = new Image();
            img.alt = '';
            img.className = p.logo ? 'is-logo' : '';
            img.onerror = function () { img.remove(); };
            img.src = p.image;
            bits.push(img);
        }
        return bits;
    }

    function all(sel, fn) { ui.root.querySelectorAll(sel).forEach(fn); }
    function text(el, words) { if (el.textContent !== words) el.textContent = words; }

    /** Show a stream in a <video> / <audio>, or nothing. */
    function show(el, stream) {
        if (el.srcObject === stream) return;
        el.srcObject = stream;
        if (stream) { var p = el.play(); if (p && p.catch) p.catch(noop); }
    }
    var mine = {};                            // my own tracks as streams, one each
    function own(line) {
        var t = S.local[line];
        if (!t) return null;
        if (!mine[line] || mine[line].getTracks()[0] !== t) mine[line] = new MediaStream([t]);
        return mine[line];
    }

    /** short: the word under the icon in the small window. */
    function button(name, icon, off, label, short, opts) {
        var b = ui.b[name], word = S.size === 'full' ? label : short, key = icon + off + label + word;
        if (b.__k !== key) {
            b.__k = key;
            b.querySelector('i').innerHTML = svg(icon, off);
            b.querySelector('span').textContent = word;
            b.title = label;
            b.setAttribute('aria-label', label);
        }
        b.disabled = !!opts.disabled;
        b.classList.toggle('is-off', !!off);
        b.classList.toggle('is-on', !!opts.on);
    }

    function status() {
        if (S.phase === 'calling') return S.call && S.call.rang ? 'Ringing…' : 'Calling…';
        if (S.phase === 'live' && !S.note) return clock(Math.max(0, Math.floor((Date.now() - S.liveAt) / 1000)));
        return S.note;
    }
    function clock(n) {
        var h = Math.floor(n / 3600), m = Math.floor(n % 3600 / 60), s = n % 60;
        return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
    }
    setInterval(function () { if (ui && S.phase === 'live') all('[data-status]', function (el) { text(el, status()); }); }, 1000);

    function draw() {
        if (S.phase === 'idle' && !ui) return;
        build();

        var p = S.person || { name: '' }, sig = [p.name, p.role, p.image].join('|');
        if (sig !== ui.sig) {
            ui.sig = sig;
            all('[data-av]', function (el) { el.replaceChildren.apply(el, face(p)); });
            all('[data-name]', function (el) { text(el, p.name || 'Call'); });
            all('[data-role]', function (el) { text(el, p.role || ''); });
        }

        // ── Someone is calling ──
        ui.ring.hidden = S.phase !== 'incoming';
        if (S.phase === 'incoming') {
            text(ui.ring.querySelector('[data-kind]'), S.kind === 'video' ? 'Incoming video call' : 'Incoming voice call');
            ui.ring.querySelector('u').innerHTML = svg(S.kind === 'video' ? 'cam' : 'phone');
            ui.b.accept.disabled = S.busy;
        }

        // ── "Can I see your screen?" ──
        ui.shade.hidden = !(S.asked && inCall());
        if (!ui.shade.hidden) {
            text(ui.shade.querySelector('h3'), first() + ' wants to see your screen');
            text(ui.shade.querySelector('p'), 'After Yes, your browser asks what to show: pick Entire screen and press Share. They can only look, and you can stop at any time.');
        }

        // ── The call ──
        var on = inCall() || S.phase === 'over';
        ui.win.hidden = !on;
        if (!on) {
            leaveFull();
            ['main', 'side', 'self', 'voice'].forEach(function (k) { show(ui.v[k], null); });
            return;
        }

        var seeScreen = S.them.screen && S.remote.screen, seeCam = S.them.cam && S.remote.cam;
        show(ui.v.voice, S.remote.mic);
        show(ui.v.main, seeScreen ? S.remote.screen : seeCam ? S.remote.cam : null);
        show(ui.v.side, seeScreen && seeCam ? S.remote.cam : null);
        show(ui.v.self, own('cam'));

        ui.win.classList.toggle('is-full', S.size === 'full');
        ui.win.classList.toggle('is-screen', !!seeScreen);
        ui.win.classList.toggle('has-main', !!(seeScreen || seeCam));
        ui.win.classList.toggle('is-over', S.phase === 'over');
        ui.win.classList.toggle('is-wait', S.phase === 'calling' || S.phase === 'connecting');
        ui.win.classList.toggle('is-sharing', !!S.local.screen);
        ui.v.side.hidden = !(seeScreen && seeCam);
        ui.v.self.hidden = !S.local.cam;
        // In an open chat, above the box one types in.
        var typing = document.getElementById('chatScroll');
        try { typing = typing || (frame && frame.contentDocument.getElementById('chatScroll')); } catch (e) {}
        ui.win.style.bottom = S.size !== 'full' && typing ? '86px' : '';
        if (S.size === 'full') ui.win.style.transform = ''; else place();

        all('[data-status]', function (el) { text(el, status()); });
        var tag = ui.root.querySelector('[data-tag="screen"]'), mute = ui.root.querySelector('[data-tag="mute"]');
        tag.hidden = !seeScreen;
        text(tag, first() + '’s screen');
        mute.hidden = S.phase !== 'live' || S.them.mic;
        text(mute.querySelector('i'), 'Muted');
        text(ui.root.querySelector('.lc-share span'), 'You are sharing your screen');

        var talk = S.local.mic && S.micOn, ready = S.phase === 'live';
        button('mic', 'mic', !talk, talk ? 'Mute' : 'Unmute', talk ? 'Mute' : 'Unmute', {});
        button('cam', 'cam', !S.local.cam, S.local.cam ? 'Camera off' : 'Camera on', 'Camera', {});
        button('share', 'screen', false, S.local.screen ? 'Stop sharing' : 'Share my screen', S.local.screen ? 'Stop' : 'Share', { on: S.local.screen, disabled: !ready });
        button('ask', 'eye', false, S.asking ? 'Asked, waiting…' : 'See their screen', S.asking ? 'Asked…' : 'Their screen', { on: S.asking, disabled: !ready || S.them.screen });
        var size = ui.b.size, small = S.size !== 'full';
        if (size.__k !== small) { size.__k = small; size.innerHTML = svg(small ? 'max' : 'min'); size.title = small ? 'Open large' : 'Make small'; }
    }

    // The small window can be moved off whatever it covers.
    var spot = { x: 0, y: 0 };
    function place() {
        var r = ui.win.getBoundingClientRect(), old = ui.win.style.transform;
        ui.win.style.transform = 'none';
        r = ui.win.getBoundingClientRect();
        var x = Math.min(window.innerWidth - r.right - 4, Math.max(8 - r.left, spot.x));
        var y = Math.min(window.innerHeight - r.bottom - 4, Math.max(8 - r.top, spot.y));
        ui.win.style.transform = r.width ? 'translate(' + x + 'px,' + y + 'px)' : old;
        if (r.width) spot = { x: x, y: y };
    }
    function drag(head) {
        head.addEventListener('pointerdown', function (e) {
            if (S.size === 'full' || e.target.closest('button')) return;
            var from = { x: e.clientX - spot.x, y: e.clientY - spot.y };
            head.setPointerCapture(e.pointerId);
            head.onpointermove = function (m) { spot = { x: m.clientX - from.x, y: m.clientY - from.y }; place(); };
            head.onpointerup = head.onpointercancel = function () { head.onpointermove = null; };
        });
    }
    window.addEventListener('resize', function () { if (ui && !ui.win.hidden && S.size !== 'full') place(); });

    // ═══ 7. Going from page to page during a call ══════════════════════════

    var frame = null, covered = false;

    /** Open the next page inside a frame over this one; the call stays here. */
    function openInside(url) {
        if (!frame) {
            frame = document.createElement('iframe');
            frame.id = 'lms-call-frame';
            frame.setAttribute('allow', 'microphone; camera; display-capture; fullscreen; clipboard-write; clipboard-read');
            frame.addEventListener('load', arrived);
            document.body.appendChild(frame);
        }
        frame.src = url;                      // stays unseen until a page has come (a download never does)
    }

    function arrived() {
        var w, href;
        try { w = frame.contentWindow; href = w.location.href; } catch (e) { return; }
        if (href === 'about:blank') return;

        if (!covered) {
            covered = true;
            window.__lmsCovered = true;       // the page underneath stops asking the server for news
            clearInterval(window.__superlmsAutoRefresh);
            frame.classList.add('is-on');
            Array.prototype.slice.call(document.body.children).forEach(function (el) {
                if (el === frame || (ui && el === ui.root) || el.id === 'lms-toasts' || /^(SCRIPT|STYLE|LINK|TEMPLATE)$/.test(el.tagName)) return;
                el.remove();
            });
        }
        if (title === null) document.title = w.document.title;
        try { history.replaceState(history.state, '', href); } catch (e) {}
        watch(w);
    }

    function watch(w) {
        var nav = w.navigation;
        if (nav && nav.addEventListener) {
            nav.addEventListener('navigate', function (e) {
                if (!e.cancelable || e.hashChange || e.formData || e.downloadRequest != null) return;
                if (e.destination.sameDocument || e.navigationType === 'reload' || e.navigationType === 'traverse') return;
                if (go(e.destination.url, w)) e.preventDefault();
            });
            return;
        }
        // Without the Navigation API: the links at least.
        w.document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            var a = e.target.closest && e.target.closest('a[href]');
            if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download') || (a.getAttribute('href') || '').charAt(0) === '#') return;
            if (/^https?:/.test(a.href) && go(a.href, w)) e.preventDefault();
        });
    }

    /** Take a page change over? true when we did. */
    function go(url, w) {
        var here = w === window, ours = false;
        try { ours = new URL(url).origin === location.origin; } catch (e) {}

        if (!inCall()) {
            if (here) return false;           // no call: the page goes as it always does
            if (ours) { window.location.assign(url); return true; }   // the call is over: back to a page of its own
            window.location.assign(url);
            return true;
        }
        if (!ours) { window.open(url, '_blank', 'noopener'); return true; }   // another site: beside the call, not over it
        if (here) { openInside(url); return true; }
        return false;                         // already inside the frame
    }
    watch(window);

    window.addEventListener('beforeunload', function (e) { if (inCall()) { e.preventDefault(); e.returnValue = ''; } });

    // ═══ 8. Begin ══════════════════════════════════════════════════════════

    window.lmsCall = { start: start, inCall: inCall };

    // This tab was on a call when it was reloaded: go back to it.
    var before = 0;
    try { before = parseInt(sessionStorage.getItem(KEY) || '0', 10); } catch (e) {}
    if (before && window.RTCPeerConnection) {
        api('GET', '/poll?call=' + before + '&after=999999999').then(function (d) {
            var c = d.call;
            if (!c || (c.status !== 'active' && !(c.status === 'ringing' && c.mine)) || S.phase !== 'idle') { forget(); askAgain(); return; }
            S.call = c; S.person = c.person; S.kind = c.kind; S.after = c.last; S.phase = 'calling';
            S.size = 'mini'; S.back = true;
            openMedia(S);
            if (c.status === 'active') { join(); S.note = 'Reconnecting…'; } else ringStart(false);
            draw();
            askAgain(true);
        }).catch(function () { forget(); askAgain(); });
    } else {
        askAgain(true);
    }
})();
