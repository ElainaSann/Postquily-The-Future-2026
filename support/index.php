<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'support'; $page_title = 'Dukungan Personal';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

$sociabuzz_url = 'https://sociabuzz.com/silokusuma/support';

require '../includes/header.php';
?>

<style>
.feed-center { max-width: none !important; }
.support-card { transition: transform .2s, box-shadow .2s; }
.support-card:hover { transform: translateY(-2px); box-shadow: 0 8px 30px rgba(0,0,0,.1) !important; }
</style>

<div class="p-4 text-center border-bottom" style="background:linear-gradient(135deg,#f8f9ff,#fff);">
    <h4 class="fw-bold mb-1">❤️ Dukungan Personal</h4>
    <p class="text-muted mb-0">Berikan semangat dan dukungan untuk Postquily</p>
</div>

<div class="p-3 p-md-5" style="max-width:700px;margin:0 auto;">
    <div class="row g-3 mb-4" id="messagesContainer">
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-5 support-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-start gap-3">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle bg-light d-flex align-items-center justify-content-center" style="width:44px;height:44px;">
                                <i class="bi bi-person text-muted"></i>
                            </div>
                        </div>
                        <div>
                            <small class="text-muted fw-bold">Anonim #1</small>
                            <p class="mb-1" style="font-size:.92rem;">Semangat terus untuk Postquily! 🚀</p>
                            <small class="text-muted">— Tetap berkarya dan jangan menyerah!</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-5 support-card">
                <div class="card-body p-4">
                    <div class="d-flex align-items-start gap-3">
                        <div class="flex-shrink-0">
                            <div class="rounded-circle bg-light d-flex align-items-center justify-content-center" style="width:44px;height:44px;">
                                <i class="bi bi-person text-muted"></i>
                            </div>
                        </div>
                        <div>
                            <small class="text-muted fw-bold">Anonim #2</small>
                            <p class="mb-1" style="font-size:.92rem;">Terima kasih Postquily, terus berkembang ya! 💪</p>
                            <small class="text-muted">— Sukses selalu untuk kalian!</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-5 mb-4">
        <div class="card-body p-4">
            <h5 class="fw-bold mb-3">Berikan Dukungan</h5>
            <form id="supportForm">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Pesan <span class="text-danger">*</span></label>
                    <textarea name="message" class="form-control bg-light border-0 rounded-4" rows="4" placeholder="Tulis pesan dukungan..." required></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Nama <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control bg-light border-0 rounded-4" placeholder="Nama kamu" required>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted">Nominal <span class="text-muted fw-normal">(tidak wajib, Minimal Rp1.000)</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-0 rounded-start-4 fw-bold">Rp</span>
                        <input type="number" name="nominal" class="form-control bg-light border-0" placeholder="1000" min="1000" step="1000">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary rounded-pill w-100 fw-bold py-2" id="supportBtn">
                    <i class="bi bi-send me-1"></i> Kirim Dukungan
                </button>
            </form>
        </div>
    </div>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
const sociabuzzUrl = <?= json_encode($sociabuzz_url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const supportSubmitUrl = '../api/support_submit.php';

function addSupportMessage(name, message) {
    var container = document.getElementById('messagesContainer');
    var col = document.createElement('div');
    col.className = 'col-12';

    var card = document.createElement('div');
    card.className = 'card border-0 shadow-sm rounded-5 support-card';

    var body = document.createElement('div');
    body.className = 'card-body p-4';

    var flex = document.createElement('div');
    flex.className = 'd-flex align-items-start gap-3';

    var iconWrap = document.createElement('div');
    iconWrap.className = 'flex-shrink-0';
    var avatar = document.createElement('div');
    avatar.className = 'rounded-circle bg-light d-flex align-items-center justify-content-center';
    avatar.style.width = '44px';
    avatar.style.height = '44px';
    var icon = document.createElement('i');
    icon.className = 'bi bi-person text-muted';
    avatar.appendChild(icon);
    iconWrap.appendChild(avatar);

    var textWrap = document.createElement('div');
    var nameEl = document.createElement('small');
    nameEl.className = 'text-muted fw-bold';
    nameEl.textContent = name || 'Anonim';

    var msgEl = document.createElement('p');
    msgEl.className = 'mb-1';
    msgEl.style.fontSize = '.92rem';
    msgEl.textContent = message || '';

    var timeEl = document.createElement('small');
    timeEl.className = 'text-muted';
    timeEl.textContent = '— Baru saja';

    textWrap.appendChild(nameEl);
    textWrap.appendChild(msgEl);
    textWrap.appendChild(timeEl);

    flex.appendChild(iconWrap);
    flex.appendChild(textWrap);
    body.appendChild(flex);
    card.appendChild(body);
    col.appendChild(card);

    container.insertBefore(col, container.firstChild);
}

function submitSupportPayload(btn, nm, msg, nominal, onSuccessClearKeys) {
    fetch(supportSubmitUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': getCsrfToken()
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            message: msg,
            name: nm,
            nominal: nominal || null
        })
    })
    .then(function(res) {
        return res.json().catch(function() { return { success: false }; }).then(function(data) {
            return { ok: res.ok, data: data };
        });
    })
    .then(function(result) {
        if (!result.ok || !result.data || !result.data.success) {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send me-1"></i> Kirim Dukungan';
            btn.classList.remove('btn-dark', 'btn-success');
            btn.classList.add('btn-primary');
            if (window.notyf) {
                window.notyf.error((result.data && (result.data.error || result.data.message)) || 'Gagal mengirim dukungan.');
            }
            return;
        }
        setTimeout(function() {
            btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> Successful';
            btn.classList.remove('btn-dark');
            btn.classList.add('btn-success');
            addSupportMessage(nm, msg);
            onSuccessClearKeys.forEach(function(k) { localStorage.removeItem(k); });
            setTimeout(function() {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-send me-1"></i> Kirim Dukungan';
                btn.classList.remove('btn-success');
                btn.classList.add('btn-primary');
            }, 3000);
        }, 2000);
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-send me-1"></i> Kirim Dukungan';
        btn.classList.remove('btn-dark', 'btn-success');
        btn.classList.add('btn-primary');
    });
}

document.getElementById('supportForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = document.getElementById('supportBtn');
    const nominal = this.querySelector('[name="nominal"]').value.trim();

    localStorage.setItem('support_message', this.querySelector('[name="message"]').value);
    localStorage.setItem('support_name', this.querySelector('[name="name"]').value);

    if (nominal && parseInt(nominal, 10) >= 1000) {
        localStorage.setItem('support_nominal', nominal);
        localStorage.setItem('support_redirect', '1');
        window.location.href = sociabuzzUrl;
    } else {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Loading';
        btn.classList.remove('btn-primary');
        btn.classList.add('btn-dark');
        var msg = localStorage.getItem('support_message');
        var nm = localStorage.getItem('support_name');
        submitSupportPayload(btn, nm, msg, null, ['support_message', 'support_name']);
    }
});

(function() {
    var redirected = localStorage.getItem('support_redirect');
    if (redirected === '1') {
        localStorage.removeItem('support_redirect');
        var btn = document.getElementById('supportBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Loading payment';
        btn.classList.remove('btn-primary');
        btn.classList.add('btn-dark');

        var nominal = localStorage.getItem('support_nominal');
        var msg = localStorage.getItem('support_message');
        var nm = localStorage.getItem('support_name');
        submitSupportPayload(btn, nm, msg, nominal, ['support_message', 'support_name', 'support_nominal']);
    }
})();
</script>

<?php require '../includes/footer.php'; ?>
