/**
 * Postquily Core Frontend Helpers
 * Loaded after bootstrap.bundle.min.js, notyf.min.js, and runtime globals.
 */
var isLoggedIn = Boolean(window.PQ_IS_LOGGED_IN);
var currentUserId = (window.PQ_CURRENT_USER_ID !== undefined) ? window.PQ_CURRENT_USER_ID : null;
var ROOT_PATH = window.ROOT_PATH || "";
var API_PATH = window.API_PATH || (ROOT_PATH + "api/");
window.ROOT_PATH = ROOT_PATH;
window.API_PATH = API_PATH;

function getQrApiPath() {
    var path = window.location.pathname;
    if (path === '/' || path === '/index.php') return 'api/';
    var depth = path.split('/').length - 2;
    var prefix = '';
    for (var i = 0; i < depth; i++) prefix += '../';
    return prefix + 'api/';
}
var QR_API_PATH = getQrApiPath();

let qrPollInterval = null;
let qrRefreshInterval = null;
let qrCodeData = null;

function showQRLogin() {
    document.getElementById('qrLoginDefault').style.display = 'none';
    document.getElementById('qrLoginView').style.display = 'block';
    document.getElementById('qrCodeContainer').innerHTML = '<div class="spinner-border text-dark" role="status"></div>';
    document.getElementById('qrLoginStatus').style.display = 'block';
    document.getElementById('qrLoginSuccess').style.display = 'none';
    document.getElementById('qrLoginExpired').style.display = 'none';

    qrCodeData = null;
    generateQR();
    qrRefreshInterval = setInterval(generateQR, 10000);
}

function generateQR() {
    var expireCode = qrCodeData ? qrCodeData.code : '';
    var url = QR_API_PATH + 'qr_login.php?action=create';
    if (expireCode) url += '&expire_code=' + encodeURIComponent(expireCode);
    fetch(url)
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            qrCodeData = data;
            const qrText = JSON.stringify({c: data.code, t: data.token});
            const qrImg = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(qrText);
            document.getElementById('qrCodeContainer').innerHTML = '<img src="' + qrImg + '" alt="QR Code" style="border-radius:8px;width:200px;height:200px;">';
            startQRPolling(data.code);
        })
        .catch(function(err) {
            console.error('QR Login Error:', err);
        });
}

function hideQRLogin() {
    stopQRPolling();
    if (qrRefreshInterval) {
        clearInterval(qrRefreshInterval);
        qrRefreshInterval = null;
    }
    document.getElementById('qrLoginView').style.display = 'none';
    document.getElementById('qrLoginDefault').style.display = 'block';
}

function startQRPolling(code) {
    stopQRPolling();
    qrPollInterval = setInterval(function() {
        fetch(QR_API_PATH + 'qr_login.php?action=check&code=' + encodeURIComponent(code))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.success) return;
                if (data.status === 'approved') {
                    stopQRPolling();
                    if (qrRefreshInterval) {
                        clearInterval(qrRefreshInterval);
                        qrRefreshInterval = null;
                    }
                    document.getElementById('qrLoginStatus').style.display = 'none';
                    document.getElementById('qrLoginSuccess').style.display = 'block';
                    setTimeout(function() { window.location.href = ROOT_PATH + (data.redirect || 'index.php'); }, 1000);
                }
            })
            .catch(function() {});
    }, 2000);
}

function stopQRPolling() {
    if (qrPollInterval) {
        clearInterval(qrPollInterval);
        qrPollInterval = null;
    }
}

const authModalEl = document.getElementById('authModal');
if (authModalEl) {
    authModalEl.addEventListener('hidden.bs.modal', function () {
        hideQRLogin();
        hideResetPassword();
        if (typeof window.regGoStep === 'function') {
            window.regGoStep(1);
        }
    });
}

const postModalEl = document.getElementById('postModal');
if (postModalEl) {
    postModalEl.addEventListener('shown.bs.modal', function () {
        document.querySelector('.nav-center-btn').classList.add('active');
    });
    postModalEl.addEventListener('hidden.bs.modal', function () {
        document.querySelector('.nav-center-btn').classList.remove('active');
    });
}

// Disable inspect element
document.oncontextmenu = function(e) { e.preventDefault(); return false; };
document.onkeydown = function(e) {
    if (e.keyCode === 123 || (e.ctrlKey && e.shiftKey && e.keyCode === 73) || (e.ctrlKey && e.shiftKey && e.keyCode === 74) || (e.ctrlKey && e.keyCode === 85)) {
        e.preventDefault();
        return false;
    }
};
!function(){try{new Event('test'),Event.prototype.preventDefault()}catch(e){var n=Event.prototype.preventDefault;Event.prototype.preventDefault=function(){n.call(this),Object.defineProperty(this,'defaultPrevented',{get:function(){return!0},configurable:!0})}}}();

// Custom iOS-style right-click menu
let contextMenuTarget = null;
let contextCommentNode = null;
const contextMenu = document.getElementById('iosContextMenu');
const commentDeleteItem = document.getElementById('commentDeleteItem');

document.addEventListener('contextmenu', function(e) {
    const target = e.target;
    const copyable = target.closest('.copyable-text');
    
    if (copyable) {
        e.preventDefault();
        contextMenuTarget = copyable;
        contextCommentNode = copyable.closest('.comment-node');
        
        let x = e.clientX;
        let y = e.clientY;
        
        if (commentDeleteItem) {
            if (contextCommentNode && currentUserId !== null) {
                const commentUserId = parseInt(contextCommentNode.dataset.userId);
                const canDel = contextCommentNode.dataset.canDelete === '1' || commentUserId === currentUserId;
                commentDeleteItem.style.display = canDel ? 'flex' : 'none';
            } else {
                commentDeleteItem.style.display = 'none';
            }
        }
        
        contextMenu.style.display = 'block';
        
        setTimeout(function() {
            var rect = contextMenu.getBoundingClientRect();
            if (x + rect.width > window.innerWidth) x = window.innerWidth - rect.width - 10;
            if (y + rect.height > window.innerHeight) y = window.innerHeight - rect.height - 10;
            contextMenu.style.left = x + 'px';
            contextMenu.style.top = y + 'px';
        }, 10);
    }
});

document.addEventListener('click', function(e) {
    if (!contextMenu.contains(e.target)) {
        contextMenu.style.display = 'none';
    }
});

document.addEventListener('scroll', function() {
    contextMenu.style.display = 'none';
});

function contextCopy() {
    if (contextMenuTarget) {
        const text = contextMenuTarget.textContent.trim();
        navigator.clipboard.writeText(text).then(function() {
            triggerNotif('Copied to clipboard', 'info');
        }).catch(function() {
            triggerNotif('Failed to copy', 'info');
        });
    }
    contextMenu.style.display = 'none';
}

function contextPaste() {
    contextMenu.style.display = 'none';
    navigator.clipboard.readText().then(function(text) {
        const activeEl = document.activeElement;
        if (activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA')) {
            var start = activeEl.selectionStart;
            var end = activeEl.selectionEnd;
            var val = activeEl.value;
            activeEl.value = val.substring(0, start) + text + val.substring(end);
            activeEl.selectionStart = activeEl.selectionEnd = start + text.length;
            activeEl.focus();
        }
    }).catch(function() {});
}

function removeCommentNodeEl(node) {
    if (!node) return;
    node.style.opacity = '0';
    node.style.transition = 'opacity .3s';
    setTimeout(() => {
        const children = node.querySelector('.comment-children');
        if (children) children.remove();
        node.remove();
    }, 300);
}

function performCommentDelete(commentId, node) {
    if (!commentId) return;
    postApiForm('delete_comment.php', { comment_id: commentId })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'deleted') {
                removeCommentNodeEl(node);
                triggerNotif('Comment deleted', 'info');
            } else if (data.message === 'login_required') {
                showAuthModal();
            } else {
                triggerNotif(data.message || 'Gagal menghapus komentar', 'error');
            }
        })
        .catch(() => triggerNotif('Network error', 'error'));
}

function deleteCommentNode(commentId, btn) {
    if (!isLoggedIn) { showAuthModal(); return; }
    const node = btn ? btn.closest('.comment-node') : null;
    if (!confirm('Hapus komentar ini?')) return;
    performCommentDelete(commentId, node);
}

function contextDeleteComment() {
    contextMenu.style.display = 'none';
    if (!contextCommentNode || !isLoggedIn) return;
    const commentId = parseInt(contextCommentNode.dataset.commentId);
    if (!commentId) return;
    if (!confirm('Delete this comment?')) return;
    performCommentDelete(commentId, contextCommentNode);
}


function postApiForm(endpoint, params) {
    const csrf = typeof getCsrfToken === 'function' ? getCsrfToken() : (window.POSTQUILY_CSRF || '');
    let body;
    if (params instanceof FormData) {
        body = params;
        if (!body.has('csrf_token')) body.append('csrf_token', csrf);
    } else {
        body = new URLSearchParams();
        if (params && typeof params === 'object') {
            Object.keys(params).forEach(function(k) {
                if (params[k] !== undefined && params[k] !== null) {
                    body.set(k, String(params[k]));
                }
            });
        }
        body.set('csrf_token', csrf);
    }
    return fetch(API_PATH + endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': csrf },
        body: body
    });
}
window.postApiForm = postApiForm;
function showAuthModal(tab) {
    var modalEl = document.getElementById('authModal');
    if (!modalEl) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();
    if (tab === 'register' || tab === 'reg') {
        var regBtn = document.querySelector('button[data-bs-target="#reg"]');
        if (regBtn) {
            bootstrap.Tab.getOrCreateInstance(regBtn).show();
        }
    }
}
window.showAuthModal = showAuthModal;
function checkAuth(e) {
    if (!isLoggedIn) { if(e) e.preventDefault(); showAuthModal(); return false; }
    return true;
}

function formatCompactCount(num) {
    var parsed = parseInt(num, 10);
    if (isNaN(parsed)) return '0';
    var sign = parsed < 0 ? '-' : '';
    var n = Math.abs(parsed);
    if (n < 100000) return sign + String(n);
    var tiers = [
        [1000000000, 100000000, 'b'],
        [1000000,    100000,    'm'],
        [100000,     100,       'k']
    ];
    for (var i = 0; i < tiers.length; i++) {
        if (n >= tiers[i][0]) {
            var scaled = Math.floor(n / tiers[i][1]);
            var whole = Math.floor(scaled / 10);
            var dec = scaled % 10;
            return sign + whole + (dec > 0 ? '.' + dec : '') + tiers[i][2];
        }
    }
    return sign + String(n);
}

function likePost(postId) {
    if (!checkAuth()) return;
    const btn = document.getElementById('like-btn-'+postId);
    if (btn.disabled) return; btn.disabled = true;
    postApiForm('like.php', { like_post: postId, post_id: postId }).then(r=>r.json()).then(data=>{
        if (data.status==='liked'){btn.classList.add('active');btn.querySelector('i').classList.replace('bi-heart','bi-heart-fill')}
        else if(data.status==='unliked'){btn.classList.remove('active');btn.querySelector('i').classList.replace('bi-heart-fill','bi-heart')}
        else if(data.message==='login_required') showAuthModal();
        if(data.count!==undefined) btn.querySelector('.count').innerText=formatCompactCount(data.count);
        btn.disabled=false;
    }).catch(()=>btn.disabled=false);
}

function repostPost(postId) {
    if (!checkAuth()) return;
    const btn = document.getElementById('repost-btn-'+postId);
    if (btn.disabled) return; btn.disabled = true;
    postApiForm('repost.php', { repost: postId, post_id: postId }).then(r=>r.json()).then(data=>{
        if(data.status==='reposted') btn.classList.add('active');
        else if(data.status==='unreposted') btn.classList.remove('active');
        if(data.count!==undefined) btn.querySelector('.count').innerText=formatCompactCount(data.count);
        btn.disabled=false;
    }).catch(()=>btn.disabled=false);
}

function bookmarkPost(postId) {
    if (!checkAuth()) return;
    const btn = document.getElementById('bookmark-btn-'+postId);
    if (btn.disabled) return; btn.disabled = true;
    postApiForm('bookmark.php', { bookmark: postId, post_id: postId }).then(r=>r.json()).then(data=>{
        if(data.status==='saved'){btn.classList.add('active');btn.querySelector('i').classList.replace('bi-bookmark','bi-bookmark-fill')}
        else if(data.status==='removed'){btn.classList.remove('active');btn.querySelector('i').classList.replace('bi-bookmark-fill','bi-bookmark')}
        btn.disabled=false;
    }).catch(()=>btn.disabled=false);
}

let pendingDeleteId = null;

function deletePost(postId) {
    pendingDeleteId = postId;
    const modalEl = document.getElementById('deleteConfirmModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

document.addEventListener('click', function(e) {
    const yesBtn = e.target && e.target.closest ? e.target.closest('#deleteConfirmYes') : null;
    if (yesBtn) {
        const postId = pendingDeleteId;
        pendingDeleteId = null;
        const modalEl = document.getElementById('deleteConfirmModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
        if (!postId) return;
        postApiForm('delete_post.php', { post_id: postId }).then(r=>r.json()).then(data=>{
            if(data.status==='deleted'){
                const el=document.getElementById('post-'+postId);
                if(el){el.style.opacity='0';el.style.transition='opacity .3s';setTimeout(()=>el.remove(),300)}
                triggerNotif('Post deleted', 'info');
            } else {
                triggerNotif(data.message || 'You are not allowed to delete this post', 'error');
            }
        }).catch(()=>triggerNotif('Network error', 'error'));
        return;
    }
    const noBtn = e.target && e.target.closest ? e.target.closest('#deleteConfirmNo') : null;
    if (noBtn) {
        pendingDeleteId = null;
        const modalEl = document.getElementById('deleteConfirmModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
    }
});

document.addEventListener('hidden.bs.modal', function(e) {
    if (e.target && e.target.id === 'deleteConfirmModal') {
        pendingDeleteId = null;
    }
});

const PQ_STICKER_CSRF = typeof getCsrfToken === 'function' ? getCsrfToken() : (window.POSTQUILY_CSRF || '');
window._pqStickerSelectCb = null;
window._pqStickerModalInst = null;

function deletePqStickerFromModal(stickerId, ev) {
    if (ev) { ev.preventDefault(); ev.stopPropagation(); }
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('sticker_id', String(stickerId));
    fd.append('csrf_token', PQ_STICKER_CSRF);
    postApiForm('sticker.php', fd)
        .then(r => r.json())
        .then(data => {
            if (data && data.success) {
                renderPqStickerGrid(data);
                triggerNotif('Stiker dihapus.', 'info');
            } else {
                triggerNotif((data && data.error) || 'Gagal menghapus stiker.', 'error');
            }
        })
        .catch(() => triggerNotif('Koneksi gagal saat menghapus stiker.', 'error'));
}

function renderPqStickerGrid(data) {
    const quotaEl = document.getElementById('pqStickerQuotaLabel');
    const grid = document.getElementById('pqStickerGrid');
    if (quotaEl && data) {
        quotaEl.textContent = 'Kuota bulan ini: ' + (data.used ?? 0) + ' / ' + (data.limit ?? 10) + ' stiker GIF';
    }
    if (!grid) return;
    const stickers = (data && Array.isArray(data.stickers)) ? data.stickers : [];
    if (!stickers.length) {
        grid.innerHTML = '<div class="text-muted small text-center py-3" style="grid-column:1/-1;">Belum ada stiker GIF. Upload file .gif di bawah!</div>';
        return;
    }
    grid.innerHTML = '';
    stickers.forEach(function(st) {
        const wrap = document.createElement('div');
        wrap.className = 'position-relative';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-light p-1 rounded-3 border w-100 d-flex align-items-center justify-content-center';
        btn.style.height = '72px';
        btn.title = st.name || 'Sticker GIF';
        const img = document.createElement('img');
        img.src = ROOT_PATH + String(st.file_path || '').replace(/^\/+/, '');
        img.alt = st.name || 'Sticker';
        img.loading = 'lazy';
        img.decoding = 'async';
        img.style.maxWidth = '100%';
        img.style.maxHeight = '62px';
        img.style.objectFit = 'contain';
        btn.appendChild(img);
        btn.onclick = function() {
            if (window._pqStickerModalInst) window._pqStickerModalInst.hide();
            if (typeof window._pqStickerSelectCb === 'function') {
                window._pqStickerSelectCb(st.file_path);
            }
        };
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-dark position-absolute top-0 end-0 rounded-circle';
        delBtn.style.cssText = 'width:18px;height:18px;font-size:11px;line-height:1;padding:0;transform:translate(25%,-25%);';
        delBtn.title = 'Hapus stiker';
        delBtn.innerHTML = '&times;';
        delBtn.onclick = function(ev) { deletePqStickerFromModal(st.id, ev); };
        wrap.appendChild(btn);
        wrap.appendChild(delBtn);
        grid.appendChild(wrap);
    });
}

function loadPqStickerList() {
    const grid = document.getElementById('pqStickerGrid');
    if (grid && !grid.children.length) {
        grid.innerHTML = '<div class="text-muted small text-center py-3" style="grid-column:1/-1;">Memuat stiker...</div>';
    }
    fetch(API_PATH + 'sticker.php?action=list')
        .then(r => r.json())
        .then(data => {
            if (!data || !data.success) {
                triggerNotif((data && data.error) || 'Gagal memuat stiker', 'error');
                return;
            }
            requestAnimationFrame(function() {
                renderPqStickerGrid(data);
            });
        })
        .catch(() => triggerNotif('Gagal memuat stiker', 'error'));
}

window.openPqStickerPicker = function(onSelect) {
    if (!isLoggedIn) { showAuthModal(); return; }
    window._pqStickerSelectCb = onSelect;
    const modalEl = document.getElementById('pqStickerModal');
    if (!modalEl || !window.bootstrap) return;
    window._pqStickerModalInst = bootstrap.Modal.getOrCreateInstance(modalEl);
    var loadedAfterShow = false;
    modalEl.addEventListener('shown.bs.modal', function onShown() {
        loadedAfterShow = true;
        loadPqStickerList();
    }, { once: true });
    window._pqStickerModalInst.show();
    setTimeout(function() {
        if (!loadedAfterShow) {
            loadPqStickerList();
        }
    }, 240);
};

window.uploadPqStickerFromModal = function() {
    const fileInput = document.getElementById('pqStickerUploadFile');
    const nameInput = document.getElementById('pqStickerUploadName');
    const btn = document.getElementById('pqStickerUploadBtn');
    if (!fileInput || !fileInput.files || !fileInput.files.length) {
        triggerNotif('Pilih file GIF stiker terlebih dahulu.', 'error');
        return;
    }
    const file = fileInput.files[0];
    const isGif = file.type === 'image/gif' || /\.gif$/i.test(file.name || '');
    if (!isGif) {
        triggerNotif('Stiker hanya menerima file GIF (.gif).', 'error');
        fileInput.value = '';
        return;
    }
    if (file.size > 1024 * 1024) {
        triggerNotif('Ukuran file stiker GIF maksimal 1 MB.', 'error');
        return;
    }
    const fd = new FormData();
    fd.append('action', 'upload');
    fd.append('csrf_token', PQ_STICKER_CSRF);
    fd.append('sticker_file', file);
    fd.append('sticker_name', nameInput ? nameInput.value : '');
    if (btn) btn.disabled = true;
    postApiForm('sticker.php', fd)
        .then(r => r.json())
        .then(data => {
            if (!data || !data.success) {
                triggerNotif((data && data.error) || 'Gagal mengunggah stiker.', 'error');
                if (data) renderPqStickerGrid(data);
                return;
            }
            fileInput.value = '';
            if (nameInput) nameInput.value = '';
            renderPqStickerGrid(data);
            triggerNotif('Stiker GIF berhasil diupload!', 'info');
        })
        .catch(() => triggerNotif('Koneksi bermasalah saat upload stiker.', 'error'))
        .finally(() => { if (btn) btn.disabled = false; });
};

window.attachStickerToPostForm = function(previewId, inputId) {
    window.openPqStickerPicker(function(stickerPath) {
        const input = document.getElementById(inputId);
        const preview = document.getElementById(previewId);
        if (input) input.value = stickerPath;
        if (preview) {
            preview.classList.remove('d-none');
            preview.classList.add('d-inline-block');
            preview.style.display = 'inline-block';
            preview.innerHTML = '';
            const img = document.createElement('img');
            img.src = ROOT_PATH + String(stickerPath || '').replace(/^\/+/, '');
            img.className = 'rounded-3 border bg-light p-1';
            img.style.maxHeight = '110px';
            img.style.objectFit = 'contain';
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn btn-sm btn-dark position-absolute top-0 end-0 m-1 rounded-circle';
            rm.style.cssText = 'width:22px;height:22px;font-size:12px;line-height:1;padding:0;';
            rm.innerHTML = '&times;';
            rm.onclick = function() {
                if (input) input.value = '';
                preview.innerHTML = '';
                preview.classList.remove('d-inline-block');
                preview.classList.add('d-none');
                preview.style.display = 'none';
            };
            preview.appendChild(img);
            preview.appendChild(rm);
        }
    });
};

function toggleFollow(userId) {
    if (!checkAuth()) return;
    const btn = document.getElementById('follow-btn') || document.getElementById('follow-btn-'+userId);
    if (!btn) return;
    postApiForm('follow.php', { follow_user: userId, user_id: userId }).then(r=>r.json()).then(data=>{
        if(data.status==='followed'){btn.classList.remove('unfollow');btn.classList.add('following');btn.innerText='Following'}
        else if(data.status==='unfollowed'){btn.classList.remove('following');btn.classList.add('unfollow');btn.innerText='Follow'}
        else if(data.message==='login_required') showAuthModal();
    });
}

function focusRootComment(postId) {
    if (!checkAuth()) return;
    toggleComments(postId);
    const input=document.getElementById('comment-input-'+postId);
    if(input){input.focus();input.scrollIntoView({behavior:'smooth',block:'nearest'})}
}

function toggleComments(postId) {
    if (!checkAuth()) return;
    const section = document.getElementById('comments-post-' + postId);
    if (section) {
        const isHidden = section.style.display === 'none';
        section.style.display = isHidden ? 'block' : 'none';
        if (isHidden) {
            section.scrollIntoView({behavior:'smooth',block:'nearest'});
        }
    }
}

function toggleReplyForm(commentId, postId) {
    if (!checkAuth()) return;
    const form=document.getElementById('reply-form-'+commentId);
    if(!form) return;
    const isVisible=form.style.display!=='none';
    document.querySelectorAll('.inline-reply-form').forEach(f=>f.style.display='none');
    if(!isVisible){form.style.display='block';const i=form.querySelector('input[name="comment_content"]');if(i){i.focus();form.scrollIntoView({behavior:'smooth',block:'nearest'})}}
}

function toggleChildren(commentId) {
    const c=document.getElementById('children-'+commentId);
    const l=document.getElementById('toggle-label-'+commentId);
    if(!c) return;
    const isHidden=c.style.display==='none';
    c.style.display=isHidden?'block':'none';
    if(l){const cnt=c.querySelectorAll(':scope > .comment-node').length;l.textContent=isHidden?'Hide':formatCompactCount(cnt)+' replies'}
}

function switchTab(tabName, element) {
    document.querySelectorAll('.profile-tab-item').forEach(el => el.classList.remove('active'));
    if (element) element.classList.add('active');
    ['posts', 'badges', 'analytics', 'drafts'].forEach(name => {
        const el = document.getElementById('tab-' + name);
        if (el) el.style.display = (tabName === name) ? 'block' : 'none';
    });
}

function openStory(url,user){
    document.getElementById('stImg').src=url;
    document.getElementById('stUser').innerText='@'+user;
    new bootstrap.Modal(document.getElementById('vStory')).show();
}

function triggerNotif(message, type = 'info', link = '') {
    var iosTypes = ['like', 'comment', 'follow', 'post', 'dm', 'ping'];
    if (isDesktop && !iosTypes.includes(type)) {
        showNotyf(message, type === 'error' ? 'error' : 'success');
        return;
    }
    const el = document.getElementById('iosNotif');
    const iconBox = document.getElementById('iosIconBox');
    const iosMsg = document.getElementById('iosMsg');
    const iosType = document.getElementById('iosType');
    const iosTime = document.getElementById('iosTime');
    
    iconBox.className = 'ios-icon';
    iosMsg.innerText = message;
    
    const typeConfig = {
        'like': { icon: 'bi-heart-fill', label: 'Like', class: 'like-icon' },
        'comment': { icon: 'bi-chat-fill', label: 'Comment', class: 'comment-icon' },
        'follow': { icon: 'bi-person-plus-fill', label: 'Follow', class: 'follow-icon' },
        'post': { icon: 'bi-rocket-takeoff-fill', label: 'New Post', class: 'post-icon' },
        'dm': { icon: 'bi-envelope-fill', label: 'Message', class: 'dm-icon' },
        'ping': { icon: 'bi-telephone-fill', label: 'Ping DM', class: 'dm-icon' },
        'info': { icon: 'bi-bell-fill', label: 'Postquily', class: '' }
    };
    
    const config = typeConfig[type] || typeConfig['info'];
    iconBox.innerHTML = '<i class="bi ' + config.icon + '"></i>';
    if (config.class) iconBox.classList.add(config.class);
    iosType.innerText = config.label;
    iosTime.innerText = 'baru';
    
    el.onclick = function() {
        if (link) window.location.href = link;
        dismissIosNotif();
    };
    
    el.classList.add('active');
    if(window.navigator.vibrate) window.navigator.vibrate([50, 100, 50]);
    clearTimeout(window.iosNotifTimeout);
    window.iosNotifTimeout = setTimeout(() => dismissIosNotif(), 5500);
}

function dismissIosNotif() {
    const el = document.getElementById('iosNotif');
    el.classList.remove('active');
    el.onclick = null;
}

// ── Infinite scroll dengan skeleton loading (halaman dengan #feed-container + #loading-trigger) ──
var feedSkeletonCount = 3;

function skeletonPostCardHtml() {
    var s = '';
    for (var i = 0; i < feedSkeletonCount; i++) {
        s +=
        '<div class="post-card border-bottom p-3 skel-card">' +
            '<div class="d-flex gap-3">' +
                '<div class="skel skel-avatar"></div>' +
                '<div class="flex-grow-1">' +
                    '<div class="d-flex align-items-center gap-2 mb-2">' +
                        '<div class="skel skel-line" style="width:84px;"></div>' +
                        '<div class="skel skel-line" style="width:40px;"></div>' +
                    '</div>' +
                    '<div class="skel skel-line w-100 mb-2"></div>' +
                    '<div class="skel skel-line" style="width:65%;"></div>' +
                    '<div class="skel skel-block my-3"></div>' +
                    '<div class="skel skel-poll mb-2"></div>' +
                    '<div class="skel skel-poll mb-3" style="width:80%;"></div>' +
                    '<div class="d-flex align-items-center gap-2">' +
                        '<div class="skel skel-action"></div>' +
                        '<div class="skel skel-action"></div>' +
                        '<div class="skel skel-action"></div>' +
                        '<div class="skel skel-action"></div>' +
                    '</div>' +
                '</div>' +
            '</div>' +
        '</div>';
    }
    return s;
}

function showFeedSkeletons(feed) {
    var wrap = document.createElement('div');
    wrap.className = 'skel-wrap';
    wrap.innerHTML = skeletonPostCardHtml();
    feed.appendChild(wrap);
    return wrap;
}

function finishFeedSkeletons(wrap, realHtml) {
    if (!wrap) return;
    if (!realHtml || !realHtml.trim()) {
        wrap.remove();
        return;
    }
    var batch = document.createElement('div');
    batch.className = 'feed-batch';
    batch.innerHTML = realHtml;
    wrap.after(batch);
    requestAnimationFrame(function () {
        requestAnimationFrame(function () { batch.classList.add('in'); });
    });
    wrap.style.transition = 'opacity .35s ease';
    wrap.style.opacity = '0';
    setTimeout(function () { wrap.remove(); }, 360);
}

var feedOffset = 10, feedLoading = false, feedNoMore = false;

function loadMoreFeed(feed, trigger) {
    if (feedNoMore || feedLoading) return;
    feedLoading = true;
    var wrap = showFeedSkeletons(feed);
    fetch(window.API_PATH + 'load_posts.php?offset=' + feedOffset)
        .then(function (r) { return r.json(); })
        .then(function (data) {
            var html = data.html || '';
            if (html && html.trim().length > 0) {
                finishFeedSkeletons(wrap, html);
                feedOffset += 10;
                if (data.has_more === false) feedNoMore = true;
            } else {
                feedNoMore = true;
                if (wrap) wrap.remove();
                if (trigger) {
                    trigger.innerHTML = '<div class="py-4 text-muted small text-center">All posts have been displayed</div>';
                }
            }
            feedLoading = false;
        })
        .catch(function () {
            feedLoading = false;
            if (wrap) wrap.remove();
        });
}

document.addEventListener('DOMContentLoaded', function () {
    var feedEl = document.getElementById('feed-container');
    var triggerEl = document.getElementById('loading-trigger');
    if (!feedEl || !triggerEl) return;
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) loadMoreFeed(feedEl, triggerEl);
            });
        }, { rootMargin: '800px 0px' });
        io.observe(triggerEl);
    } else {
        window.onscroll = function () {
            if (feedNoMore || feedLoading) return;
            if ((window.innerHeight + window.scrollY) >= document.body.offsetHeight - 800) {
                loadMoreFeed(feedEl, triggerEl);
            }
        };
    }
});

// Reveal cerita setelah shimmer skeleton
window.addEventListener('load', function () {
    var sc = document.getElementById('storyContainer');
    if (!sc) return;
    setTimeout(function () { sc.classList.add('loaded'); }, 350);
});

if (isLoggedIn) {
    let lastNotifId = 0;
    let lastDmId = 0;

    let currentActivePing = null;
    let pingAudioCtx = null;
    let pingRingInterval = null;
    let pingAutoDismissTimer = null;
    let pingDismissedIds = new Set();

    function playPingRingtone() {
        stopPingRingtone();
        try {
            const AudioCtxClass = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtxClass) return;
            pingAudioCtx = new AudioCtxClass();
            if (pingAudioCtx.state === 'suspended') {
                pingAudioCtx.resume().catch(() => {});
            }

            const ringBurst = () => {
                if (!pingAudioCtx || pingAudioCtx.state === 'closed') return;
                try {
                    const now = pingAudioCtx.currentTime;
                    const osc1 = pingAudioCtx.createOscillator();
                    const osc2 = pingAudioCtx.createOscillator();
                    const gain = pingAudioCtx.createGain();

                    osc1.type = 'sine';
                    osc2.type = 'sine';
                    osc1.frequency.setValueAtTime(440, now);
                    osc2.frequency.setValueAtTime(480, now);

                    gain.gain.setValueAtTime(0, now);
                    gain.gain.linearRampToValueAtTime(0.18, now + 0.05);
                    gain.gain.setValueAtTime(0.18, now + 1.2);
                    gain.gain.linearRampToValueAtTime(0, now + 1.25);

                    osc1.connect(gain);
                    osc2.connect(gain);
                    gain.connect(pingAudioCtx.destination);

                    osc1.start(now);
                    osc2.start(now);
                    osc1.stop(now + 1.26);
                    osc2.stop(now + 1.26);

                    if (window.navigator && window.navigator.vibrate) {
                        window.navigator.vibrate([250, 100, 250, 600]);
                    }
                } catch (e) {}
            };

            ringBurst();
            pingRingInterval = setInterval(ringBurst, 3000);
        } catch (e) {}
    }

    function stopPingRingtone() {
        if (pingRingInterval) {
            clearInterval(pingRingInterval);
            pingRingInterval = null;
        }
        if (pingAudioCtx) {
            try {
                pingAudioCtx.close().catch(() => {});
            } catch (e) {}
            pingAudioCtx = null;
        }
    }

    function showIncomingPingCall(pingData) {
        if (!pingData || !pingData.sender_username) return;
        const pingId = Number(pingData.id || 0);
        if (pingId > 0 && pingDismissedIds.has(pingId)) return;

        const modal = document.getElementById('incomingPingCallModal');
        if (!modal) return;
        if (currentActivePing && currentActivePing.sender_username === pingData.sender_username && modal.classList.contains('active')) {
            return;
        }

        currentActivePing = pingData;

        const nameEl = document.getElementById('pingCallerName');
        const statusEl = document.getElementById('pingCallStatusText');
        const avatarImg = document.getElementById('pingCallerAvatarImg');
        const avatarFallback = document.getElementById('pingCallerAvatarFallback');

        if (nameEl) nameEl.textContent = '@' + pingData.sender_username;
        if (statusEl) statusEl.innerHTML = '<span class="ping-ringing-dot"></span> Memanggil Anda di DM...';

        const rootPath = (window.ROOT_PATH || '../');
        if (pingData.sender_avatar && pingData.sender_avatar.trim() !== '') {
            let avatarSrc = pingData.sender_avatar.trim();
            if (!/^(https?:)?\/\//i.test(avatarSrc) && !avatarSrc.startsWith('/')) {
                avatarSrc = rootPath + avatarSrc.replace(/^\/+/, '');
            }
            if (avatarImg) {
                avatarImg.src = avatarSrc;
                avatarImg.classList.remove('d-none');
            }
            if (avatarFallback) avatarFallback.classList.add('d-none');
        } else {
            if (avatarImg) avatarImg.classList.add('d-none');
            if (avatarFallback) {
                avatarFallback.classList.remove('d-none');
                avatarFallback.textContent = (pingData.sender_username.charAt(0) || '?').toUpperCase();
            }
        }

        modal.classList.add('active');
        playPingRingtone();

        clearTimeout(pingAutoDismissTimer);
        pingAutoDismissTimer = setTimeout(() => {
            dismissIncomingPingCall('timeout');
        }, 28000);
    }

    function dismissIncomingPingCall(reason) {
        stopPingRingtone();
        clearTimeout(pingAutoDismissTimer);
        const modal = document.getElementById('incomingPingCallModal');
        if (modal) {
            if (reason === 'timeout') {
                const statusEl = document.getElementById('pingCallStatusText');
                if (statusEl) statusEl.innerHTML = '<span class="text-muted">Panggilan tak terjawab</span>';
                setTimeout(() => {
                    modal.classList.remove('active');
                    if (currentActivePing && currentActivePing.id) {
                        pingDismissedIds.add(Number(currentActivePing.id));
                    }
                    currentActivePing = null;
                }, 1200);
                return;
            }
            modal.classList.remove('active');
        }
        if (currentActivePing && currentActivePing.id) {
            pingDismissedIds.add(Number(currentActivePing.id));
        }
        currentActivePing = null;
    }

    function handlePingDeclineClick() {
        const ping = currentActivePing;
        dismissIncomingPingCall('decline');
        if (ping && ping.id) {
            postApiForm("ping_api.php", { action: "respond", ping_id: ping.id, response: "reject" }).catch(() => {});
        }
    }

    function handlePingAcceptClick() {
        const ping = currentActivePing;
        dismissIncomingPingCall('accept');
        if (ping && ping.id) {
            postApiForm("ping_api.php", { action: "respond", ping_id: ping.id, response: "accept" }).catch(() => {});
        }
        const targetUser = ping ? ping.sender_username : '';
        const rootPath = (window.ROOT_PATH || '../');
        const targetLink = (ping && ping.link) ? ping.link : (rootPath + 'dm/?with=' + encodeURIComponent(targetUser));

        const currentUrl = window.location.href;
        const onSameDm = currentUrl.indexOf('/dm/') !== -1 && (currentUrl.indexOf('with=' + encodeURIComponent(targetUser)) !== -1 || currentUrl.indexOf('with=' + targetUser) !== -1);

        if (onSameDm) {
            const cw = document.getElementById('chatWindow');
            if (cw) cw.scrollTop = cw.scrollHeight;
            const inp = document.getElementById('dmContent');
            if (inp) inp.focus();
        } else {
            window.location.href = targetLink;
        }
    }

    window.showIncomingPingCall = showIncomingPingCall;
    window.dismissIncomingPingCall = dismissIncomingPingCall;
    window.handlePingDeclineClick = handlePingDeclineClick;
    window.handlePingAcceptClick = handlePingAcceptClick;

    function checkNotifications() {
        fetch(API_PATH + "notif.php").then(r => r.json()).then(data => {
            if (data && data.id && data.id > lastNotifId) {
                lastNotifId = data.id;
                const type = data.type || "info";
                const link = data.link || "";
                if (type === "ping") {
                    checkDMs();
                } else {
                    triggerNotif(data.message, type, link);
                }
            }
        }).catch(() => {});
    }

    function checkDMs() {
        postApiForm("dm_api.php", {}).then(r => r.json()).then(data => {
            if (!data) return;
            if (data.ping && typeof showIncomingPingCall === 'function') {
                showIncomingPingCall(data.ping);
            }
            if (data.id && data.id > lastDmId) {
                lastDmId = data.id;
                if (!data.is_ping) {
                    triggerNotif(data.message, "dm", data.link);
                }
            }
        }).catch(() => {});
    }

    window.checkNotifications = checkNotifications;
    window.checkDMs = checkDMs;
    setInterval(() => { checkNotifications(); checkDMs(); }, 4000);
    checkNotifications();
    checkDMs();
}

// Onboarding step wizard navigation
document.addEventListener('DOMContentLoaded', function () {
    var langCards = document.querySelectorAll('.onboard-lang-card');
    langCards.forEach(function(card) {
        card.addEventListener('click', function() {
            langCards.forEach(function(c) { c.classList.remove('selected'); c.style.borderColor = '#dee2e6'; });
            card.classList.add('selected');
            card.style.borderColor = '#0d6efd';
        });
    });
    // Set Indonesian as default selected
    var defaultLang = document.querySelector('.onboard-lang-card[data-lang="id"]');
    if (defaultLang) { defaultLang.classList.add('selected'); defaultLang.style.borderColor = '#0d6efd'; }

    document.querySelectorAll('.onboard-next').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var nextStep = btn.getAttribute('data-next');
            goToOnboardStep(nextStep);
        });
    });
    document.querySelectorAll('.onboard-prev').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var prevStep = btn.getAttribute('data-prev');
            goToOnboardStep(prevStep);
        });
    });
});

function goToOnboardStep(step) {
    document.querySelectorAll('.onboard-step').forEach(function(s) { s.classList.remove('active'); });
    var target = document.getElementById('onboardStep' + step);
    if (target) target.classList.add('active');

    document.querySelectorAll('.step-indicator').forEach(function(ind) {
        var s = parseInt(ind.getAttribute('data-step'));
        ind.classList.remove('active', 'done');
        if (s == step) ind.classList.add('active');
        else if (s < step) ind.classList.add('done');
    });
}
// Maintenance mode check (realtime)
let maintenanceMode = false;
function openMaintenanceStaffLogin() {
    var mm = document.getElementById('maintenanceModal');
    if (mm) {
        var inst = bootstrap.Modal.getInstance(mm);
        if (inst) inst.hide();
    }
    maintenanceMode = false;
    var am = document.getElementById('authModal');
    if (am) {
        bootstrap.Modal.getOrCreateInstance(am).show();
    }
}
function checkMaintenanceMode() {
    fetch(API_PATH + 'maintenance_check.php', { credentials: 'same-origin', cache: 'no-store' })
        .then(r => r.json())
        .then(data => {
            var mm = document.getElementById('maintenanceModal');
            var am = document.getElementById('authModal');
            var isAuthOpen = !!(am && am.classList.contains('show'));
            if (data.maintenance && !isAuthOpen) {
                if (!maintenanceMode) {
                    maintenanceMode = true;
                    if (mm) { bootstrap.Modal.getOrCreateInstance(mm, {backdrop: 'static', keyboard: false}).show(); }
                }
            } else if (!data.maintenance && maintenanceMode) {
                maintenanceMode = false;
                if (mm) { bootstrap.Modal.getInstance(mm)?.hide(); }
            }
        }).catch(() => {});
}
document.addEventListener('hidden.bs.modal', function (e) {
    if (e.target && e.target.id === 'authModal') {
        maintenanceMode = false;
        checkMaintenanceMode();
    }
});
setInterval(checkMaintenanceMode, 3000);
checkMaintenanceMode();

document.addEventListener("DOMContentLoaded", function() {
    var isAdFreeUser = Boolean(window.PQ_IS_AD_FREE_USER);
    if (!isAdFreeUser && !localStorage.getItem("warning_shown")) {
        var wm = document.getElementById("warningModal");
        if (wm) {
            var modal = new bootstrap.Modal(wm);
            modal.show();
            wm.addEventListener("hidden.bs.modal", function () {
                localStorage.setItem("warning_shown", "1");
            });
        }
    }
});

  window.signInWithGoogle = function() {
    window.location.href = API_PATH + 'google_auth.php';
  };
  var notyf = new Notyf({
    duration: 3000,
    position: { x: 'right', y: 'bottom' },
    dismissible: true,
    ripple: true
  });
  window.notyf = notyf;
  window.showNotyf = function(msg, type) {
    if (type === 'error') notyf.error(msg);
    else notyf.success(msg);
  };
  var isDesktop = !/Android|iPhone|iPad|iPod|webOS|BlackBerry|IEMobile|Opera Mini|Mobile/i.test(navigator.userAgent);

  window.showErrorModal = function(detail) {
    document.getElementById('errorModalDetail').textContent = detail;
    new bootstrap.Modal(document.getElementById('errorModal')).show();
  };

  window.sendErrorReport = function() {
    var detail = document.getElementById('errorModalDetail').textContent;
    var btn = document.getElementById('errorModalSendBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';
    postApiForm('send_error_report.php', { detail: detail }).then(function(r) { return r.json(); }).then(function(data) {
      if (data.success) {
        notyf.success('Error report sent. Thank you!');
        bootstrap.Modal.getInstance(document.getElementById('errorModal')).hide();
      } else {
        notyf.error('Failed to send report. Please try again.');
      }
    }).catch(function() {
      notyf.error('Network error. Please try again.');
    }).finally(function() {
      btn.disabled = false;
      btn.innerHTML = '<i class="bi bi-envelope-fill"></i> Kirim Email';
    });
  };
(function(){
  var sel='button, a.btn, .btn-action, .btn-follow, .btn-send-reply, .btn-send-comment, .btn-reply-toggle, .btn-toggle-children, .chat-send-btn, .send-btn, .ios-context-item, .profile-tab-item, .settings-tab, .delete-modal-btn, .emoji-picker-toggle, .sticker-picker-toggle, .emoji-item, .sticker-item, .story-circle, .badge-item, .admin-action-btn, .admin-toggle-btn, .nav-center-btn, .link-card';
  var excl='.sidebar-left, .bottom-nav';

  document.addEventListener('click', function(e){
    var t=e.target.closest(sel);
    if(!t||t.closest(excl))return;

    if(!t.classList.contains('ripple-host')){
      var cs=getComputedStyle(t);
      if(cs.position==='static')t.style.position='relative';
      t.classList.add('ripple-host');
    }

    var r=t.getBoundingClientRect();
    var s=Math.max(r.width,r.height);
    var span=document.createElement('span');
    span.className='ripple-wave';
    span.style.width=span.style.height=s+'px';
    span.style.left=(e.clientX-r.left-s/2)+'px';
    span.style.top=(e.clientY-r.top-s/2)+'px';
    t.appendChild(span);
    span.addEventListener('animationend',function(){span.remove()});
  });
})();

// ── Link preview card: ripple + blue pressed state ──
document.addEventListener('click', function(e) {
  var card = e.target.closest('.link-card');
  if (!card) return;
  document.querySelectorAll('.link-card.active').forEach(function(c) {
    if (c !== card) c.classList.remove('active');
  });
  card.classList.add('active');
});

// ── Poll Functions ──────────────────────────────────────────────────────
var placePickerTargetForm = 'composeForm';
var placePickerTimer = null;

function escapePlaceHtml(str) {
    return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function openPlacePickerModal(targetFormId) {
    placePickerTargetForm = targetFormId || 'composeForm';
    var inp = document.getElementById('placePickerSearch');
    if (inp) inp.value = '';
    new bootstrap.Modal(document.getElementById('placePickerModal')).show();
    loadPlacePickerOptions('');
}

function loadPlacePickerOptions(query) {
    var listEl = document.getElementById('placePickerList');
    if (!listEl) return;
    listEl.innerHTML = '<div class="text-center text-muted small py-4">Mencari lokasi makan...</div>';

    fetch(API_PATH + 'places.php?q=' + encodeURIComponent(query || ''))
        .then(function(r) { return r.json(); })
        .then(function(data) {
            var places = (data && Array.isArray(data.places)) ? data.places : [];
            if (places.length === 0) {
                listEl.innerHTML = '<div class="text-center text-muted small py-4">Belum ada tempat makan ditemukan di LamanKita Order.</div>';
                return;
            }
            listEl.innerHTML = '';
            places.forEach(function(p) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'place-picker-item';
                var imgSrc = p.logo_url || p.cover_image_url || '';
                var thumbHtml = imgSrc
                    ? '<img src="' + escapePlaceHtml(imgSrc) + '" style="width:48px;height:48px;border-radius:12px;object-fit:cover;flex-shrink:0;" onerror="this.style.display=\'none\'">'
                    : '<div class="place-order-thumb" style="width:48px;height:48px;"><i class="bi bi-shop"></i></div>';
                var subText = [p.address || p.tagline, p.price_range].filter(Boolean).join(' • ');
                btn.innerHTML = thumbHtml +
                    '<div class="flex-grow-1" style="min-width:0;">' +
                    '<div class="fw-bold text-dark" style="overflow-wrap:anywhere;line-height:1.3;">' + escapePlaceHtml(p.name) + '</div>' +
                    '<div class="small text-muted" style="overflow-wrap:anywhere;line-height:1.35;margin-top:2px;">' + escapePlaceHtml(subText || 'Order online tersedia') + '</div>' +
                    '</div>' +
                    '<span class="badge bg-light text-dark border rounded-pill flex-shrink-0 align-self-center">' + Number(p.menu_count || 0) + ' menu</span>';
                btn.onclick = function() { selectPlaceForPost(p); };
                listEl.appendChild(btn);
            });
        })
        .catch(function() {
            listEl.innerHTML = '<div class="text-center text-danger small py-4">Gagal memuat lokasi makan.</div>';
        });
}

function selectPlaceForPost(place) {
    var slugInputId = placePickerTargetForm === 'mobilePostForm' ? 'mobilePlaceSlug' : 'composePlaceSlug';
    var previewId = placePickerTargetForm === 'mobilePostForm' ? 'mobilePlacePreview' : 'composePlacePreview';
    var slugInput = document.getElementById(slugInputId);
    var previewEl = document.getElementById(previewId);

    if (slugInput) slugInput.value = place.slug || '';
    if (previewEl) {
        previewEl.style.display = 'block';
        previewEl.innerHTML =
            '<div class="place-attach-chip">' +
            '<div class="d-flex align-items-center gap-2" style="min-width:0;">' +
            '<i class="bi bi-geo-alt-fill text-warning flex-shrink-0"></i>' +
            '<div style="min-width:0;">' +
            '<div class="fw-bold small text-dark" style="overflow-wrap:anywhere;line-height:1.3;">' + escapePlaceHtml(place.name) + '</div>' +
            '<div class="text-muted" style="font-size:11px;overflow-wrap:anywhere;line-height:1.35;">' + escapePlaceHtml(place.address || place.tagline || 'Siap dipesan') + '</div>' +
            '</div></div>' +
            '<button type="button" class="btn btn-sm btn-light rounded-circle border flex-shrink-0" onclick="clearSelectedPlace(\'' + escapePlaceHtml(placePickerTargetForm) + '\')" style="width:26px;height:26px;padding:0;line-height:1;">&times;</button>' +
            '</div>';
    }
    var modalEl = document.getElementById('placePickerModal');
    if (modalEl && bootstrap.Modal.getInstance(modalEl)) {
        bootstrap.Modal.getInstance(modalEl).hide();
    }
    if (typeof notyf !== 'undefined') notyf.success('Lokasi makan ditambahkan ke post!');
}

function clearSelectedPlace(formId) {
    var slugInputId = formId === 'mobilePostForm' ? 'mobilePlaceSlug' : 'composePlaceSlug';
    var previewId = formId === 'mobilePostForm' ? 'mobilePlacePreview' : 'composePlacePreview';
    var slugInput = document.getElementById(slugInputId);
    var previewEl = document.getElementById(previewId);
    if (slugInput) slugInput.value = '';
    if (previewEl) { previewEl.innerHTML = ''; previewEl.style.display = 'none'; }
}

document.addEventListener('DOMContentLoaded', function() {
    var searchInp = document.getElementById('placePickerSearch');
    if (searchInp) {
        searchInp.addEventListener('input', function() {
            clearTimeout(placePickerTimer);
            var val = searchInp.value;
            placePickerTimer = setTimeout(function() { loadPlacePickerOptions(val); }, 200);
        });
    }
    var pickerModal = document.getElementById('placePickerModal');
    if (pickerModal) {
        pickerModal.addEventListener('hidden.bs.modal', function() {
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
        });
    }
});

var aiMigrationCopy = {
    id: {
        title: 'Postquily AI',
        body: 'Fitur AI Postquily saat ini hanya tersedia di LamanKita karena AI Postquily telah migrasi ke LamanKita dan Postquily kini menjadi bagian dari ekosistem LamanKita.',
        loginBtn: 'Login ke LamanKita',
        closeBtn: 'Tutup'
    },
    en: {
        title: 'Postquily AI',
        body: 'Postquily AI is currently available exclusively on LamanKita because Postquily AI has migrated to LamanKita and Postquily is now part of the LamanKita ecosystem.',
        loginBtn: 'Login to LamanKita',
        closeBtn: 'Close'
    }
};

function setAiMigrationLang(lang) {
    var safeLang = (lang === 'en') ? 'en' : 'id';
    try { localStorage.setItem('pq_ai_notif_lang', safeLang); } catch (e) {}
    var c = aiMigrationCopy[safeLang];
    var titleEl = document.getElementById('aiNotifTitle');
    var bodyEl = document.getElementById('aiNotifBody');
    var loginEl = document.getElementById('aiNotifLoginText');
    var closeEl = document.getElementById('aiNotifCloseText');
    var btnId = document.getElementById('aiLangBtnId');
    var btnEn = document.getElementById('aiLangBtnEn');
    if (titleEl) titleEl.textContent = c.title;
    if (bodyEl) bodyEl.textContent = c.body;
    if (loginEl) loginEl.textContent = c.loginBtn;
    if (closeEl) closeEl.textContent = c.closeBtn;
    if (btnId) btnId.classList.toggle('active', safeLang === 'id');
    if (btnEn) btnEn.classList.toggle('active', safeLang === 'en');
}

function openAiMigrationNotif() {
    var geoLang = (window.PQ_EFFECTIVE_LANG === 'en') ? 'en' : 'id';
    var saved = geoLang;
    try {
        var lastGeo = localStorage.getItem('pq_ai_notif_geo_lang');
        var stored = localStorage.getItem('pq_ai_notif_lang');
        if (lastGeo === geoLang && (stored === 'en' || stored === 'id')) {
            saved = stored;
        } else {
            localStorage.setItem('pq_ai_notif_geo_lang', geoLang);
            saved = geoLang;
        }
    } catch (e) {}
    setAiMigrationLang(saved);
    var el = document.getElementById('aiMigrationNotif');
    if (!el) return;
    el.classList.add('active');
    if (window.navigator && window.navigator.vibrate) {
        window.navigator.vibrate([30, 50, 30]);
    }
}

function closeAiMigrationNotif() {
    var el = document.getElementById('aiMigrationNotif');
    if (el) el.classList.remove('active');
}

document.addEventListener('click', function(e) {
    var el = document.getElementById('aiMigrationNotif');
    if (!el || !el.classList.contains('active')) return;
    if (e.target.closest('#aiMigrationNotif') || e.target.closest('.lk-ai-header-btn') || e.target.closest('.js-ai-notif-trigger')) return;
    closeAiMigrationNotif();
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeAiMigrationNotif();
});

var currentPollIndex = -1;
var pollHiddenInput = null;
var pollTargetFormId = 'composeForm';
var pollReopenPostModal = false;

function pollNotify(msg, type) {
    if (typeof notyf !== 'undefined') {
        if (type === 'error') notyf.error(msg);
        else notyf.success(msg);
    } else if (typeof triggerNotif === 'function') {
        triggerNotif(msg, type === 'error' ? 'error' : 'info');
    }
}

function escapePollHtml(str) {
    return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function resolvePollTargetForm(preferredId) {
    if (preferredId) {
        var preferred = document.getElementById(preferredId);
        if (preferred) return preferred;
    }
    var postModalEl = document.getElementById('postModal');
    if (postModalEl && postModalEl.classList.contains('show')) {
        var mob = document.getElementById('mobilePostForm');
        if (mob) return mob;
    }
    return document.getElementById('composeForm') || document.getElementById('mobilePostForm');
}

var POLL_MAX_OPTIONS = (window.PQ_USER_PERKS && window.PQ_USER_PERKS.poll_max_options)
    ? Math.max(2, Number(window.PQ_USER_PERKS.poll_max_options))
    : 2;

function parseStoredPollOptions(raw) {
    if (!raw) return [];
    var s = String(raw).trim();
    if (!s) return [];
    if (s.charAt(0) === '[') {
        try {
            var arr = JSON.parse(s);
            if (Array.isArray(arr)) {
                return arr.map(function(v) { return String(v || '').trim(); }).filter(Boolean).slice(0, POLL_MAX_OPTIONS);
            }
        } catch (e) {}
    }
    return s.split('||').map(function(v) { return v.trim(); }).filter(Boolean).slice(0, POLL_MAX_OPTIONS);
}

function renderPollPreviewChip(formId, opts, color) {
    var previewId = formId === 'mobilePostForm' ? 'mobilePollPreview' : 'composePollPreview';
    var previewEl = document.getElementById(previewId);
    if (!previewEl) return;
    if (!Array.isArray(opts) || opts.length < 2) {
        previewEl.innerHTML = '';
        previewEl.style.display = 'none';
        return;
    }
    var safeColor = /^#[0-9a-fA-F]{6}$/.test(color) ? color : '#0d6efd';
    var summary = opts.length === 2
        ? escapePollHtml(opts[0]) + ' vs ' + escapePollHtml(opts[1])
        : escapePollHtml(opts[0]) + ' • ' + escapePollHtml(opts[1]) + ' (+' + (opts.length - 2) + ' opsi)';
    previewEl.style.display = 'block';
    previewEl.innerHTML =
        '<div class="poll-attach-chip">' +
            '<div class="d-flex align-items-center gap-2" style="min-width:0;">' +
                '<span class="flex-shrink-0 rounded-circle" style="width:12px;height:12px;display:inline-block;background:' + safeColor + ';"></span>' +
                '<div style="min-width:0;">' +
                    '<div class="fw-bold small text-dark"><i class="bi bi-bar-chart-fill me-1 text-primary"></i>Poll siap dilampirkan (' + opts.length + ' opsi)</div>' +
                    '<div class="text-muted" style="font-size:11px;overflow-wrap:anywhere;">' + summary + '</div>' +
                '</div>' +
            '</div>' +
            '<button type="button" class="btn btn-sm btn-light rounded-circle border flex-shrink-0" onclick="clearPollFromForm(\'' + escapePollHtml(formId) + '\')" title="Hapus poll" style="width:26px;height:26px;padding:0;line-height:1;">&times;</button>' +
        '</div>';
}

function clearPollFromForm(formId) {
    var form = document.getElementById(formId);
    if (form) {
        var optInp = form.querySelector('input[name="poll_options"]');
        var colInp = form.querySelector('input[name="poll_bar_color"]');
        if (optInp) optInp.remove();
        if (colInp) colInp.remove();
    }
    renderPollPreviewChip(formId, [], '');
}

function syncPollOptionRowsUI() {
    var listEl = document.getElementById('pollOptionsList');
    if (!listEl) return;
    var rows = listEl.querySelectorAll('.poll-option-row');
    var total = rows.length;
    rows.forEach(function(row, idx) {
        var inp = row.querySelector('.poll-option-input');
        var rmBtn = row.querySelector('.poll-option-remove');
        if (inp) inp.placeholder = 'Option ' + (idx + 1) + '...';
        if (rmBtn) rmBtn.style.display = total > 2 ? 'inline-flex' : 'none';
    });
    var countEl = document.getElementById('pollOptionCountLabel');
    if (countEl) countEl.textContent = total + ' / ' + POLL_MAX_OPTIONS;
    var addBtn = document.getElementById('addPollOptionBtn');
    if (addBtn) addBtn.disabled = total >= POLL_MAX_OPTIONS;
}

function addPollOptionRow(value, shouldFocus) {
    var listEl = document.getElementById('pollOptionsList');
    if (!listEl) return;
    var currentCount = listEl.querySelectorAll('.poll-option-row').length;
    if (currentCount >= POLL_MAX_OPTIONS) {
        pollNotify('Maksimal ' + POLL_MAX_OPTIONS + ' opsi poll.', 'error');
        return;
    }
    var row = document.createElement('div');
    row.className = 'poll-option-row d-flex align-items-center gap-2';

    var inp = document.createElement('input');
    inp.type = 'text';
    inp.className = 'form-control rounded-4 poll-option-input';
    inp.maxLength = 100;
    inp.value = String(value || '');

    var rmBtn = document.createElement('button');
    rmBtn.type = 'button';
    rmBtn.className = 'btn btn-sm btn-light border rounded-circle flex-shrink-0 poll-option-remove align-items-center justify-content-center';
    rmBtn.style.width = '32px';
    rmBtn.style.height = '32px';
    rmBtn.style.padding = '0';
    rmBtn.title = 'Hapus opsi';
    rmBtn.innerHTML = '&times;';
    rmBtn.onclick = function() {
        if (listEl.querySelectorAll('.poll-option-row').length <= 2) return;
        row.remove();
        syncPollOptionRowsUI();
    };

    row.appendChild(inp);
    row.appendChild(rmBtn);
    listEl.appendChild(row);
    syncPollOptionRowsUI();
    if (shouldFocus !== false) {
        inp.focus();
    }
}

function renderPollOptionInputs(initialList) {
    var listEl = document.getElementById('pollOptionsList');
    if (!listEl) return;
    listEl.innerHTML = '';
    var opts = Array.isArray(initialList) ? initialList.slice(0, POLL_MAX_OPTIONS) : [];
    while (opts.length < 2) opts.push('');
    opts.forEach(function(val) {
        addPollOptionRow(val, false);
    });
}

function openPollModal(targetFormId) {
    if (!isLoggedIn) { showAuthModal(); return; }
    var form = resolvePollTargetForm(targetFormId);
    pollTargetFormId = form ? form.id : (targetFormId || 'composeForm');

    var listEl = document.getElementById('pollOptionsList');
    var colorEl = document.getElementById('pollBarColor');
    var labelEl = document.getElementById('pollColorLabel');
    var pollModalEl = document.getElementById('pollModal');
    if (!listEl || !colorEl || !pollModalEl) return;

    var curOpts = '';
    var curColor = '#0d6efd';
    if (form) {
        var existingOpts = form.querySelector('input[name="poll_options"]');
        var existingCol = form.querySelector('input[name="poll_bar_color"]');
        if (existingOpts && existingOpts.value) curOpts = existingOpts.value;
        if (existingCol && /^#[0-9a-fA-F]{6}$/.test(existingCol.value)) curColor = existingCol.value;
    }
    var parts = parseStoredPollOptions(curOpts);
    renderPollOptionInputs(parts);
    var existingDur = form ? form.querySelector('input[name="poll_duration_days"]') : null;
    var durEl = document.getElementById('pollDurationDays');
    if (durEl) durEl.value = existingDur && existingDur.value ? existingDur.value : '1';

    var postModalEl = document.getElementById('postModal');
    if (pollTargetFormId === 'mobilePostForm' && postModalEl && postModalEl.classList.contains('show')) {
        pollReopenPostModal = true;
        var postModalInst = bootstrap.Modal.getInstance(postModalEl);
        if (postModalInst) {
            postModalEl.addEventListener('hidden.bs.modal', function onPostHidden() {
                postModalEl.removeEventListener('hidden.bs.modal', onPostHidden);
                bootstrap.Modal.getOrCreateInstance(pollModalEl).show();
            });
            postModalInst.hide();
            return;
        }
    }
    pollReopenPostModal = false;
    bootstrap.Modal.getOrCreateInstance(pollModalEl).show();
}

function confirmPoll() {
    var listEl = document.getElementById('pollOptionsList');
    var inputs = listEl ? listEl.querySelectorAll('.poll-option-input') : [];
    var opts = [];
    inputs.forEach(function(inp) {
        var val = inp.value.trim();
        if (val) opts.push(val);
    });
    var color = document.getElementById('pollBarColor').value;
    if (!/^#[0-9a-fA-F]{6}$/.test(color)) color = '#0d6efd';
    if (opts.length < 2) { pollNotify('Minimal 2 opsi poll wajib diisi!', 'error'); return; }
    if (opts.length > POLL_MAX_OPTIONS) { pollNotify('Maksimal ' + POLL_MAX_OPTIONS + ' opsi poll.', 'error'); return; }

    var form = resolvePollTargetForm(pollTargetFormId);
    if (!form) { pollNotify('Form posting tidak ditemukan.', 'error'); return; }

    var existing = form.querySelector('input[name="poll_options"]');
    if (existing) existing.remove();
    var existingColor = form.querySelector('input[name="poll_bar_color"]');
    if (existingColor) existingColor.remove();
    var existingDur = form.querySelector('input[name="poll_duration_days"]');
    if (existingDur) existingDur.remove();

    var inp = document.createElement('input');
    inp.type = 'hidden';
    inp.name = 'poll_options';
    inp.value = JSON.stringify(opts);
    form.appendChild(inp);

    var inpC = document.createElement('input');
    inpC.type = 'hidden';
    inpC.name = 'poll_bar_color';
    inpC.value = color;
    form.appendChild(inpC);

    var durSelect = document.getElementById('pollDurationDays');
    var inpD = document.createElement('input');
    inpD.type = 'hidden';
    inpD.name = 'poll_duration_days';
    inpD.value = durSelect ? durSelect.value : '1';
    form.appendChild(inpD);

    renderPollPreviewChip(form.id, opts, color);

    var pollModalEl = document.getElementById('pollModal');
    var inst = pollModalEl ? bootstrap.Modal.getInstance(pollModalEl) : null;
    if (inst) inst.hide();
    pollNotify('Poll (' + opts.length + ' opsi) ditambahkan!', 'success');
}

document.addEventListener('DOMContentLoaded', function() {
    var pollModalEl = document.getElementById('pollModal');
    if (pollModalEl) {
        pollModalEl.addEventListener('shown.bs.modal', function() {
            var firstOpt = pollModalEl.querySelector('.poll-option-input');
            if (firstOpt) firstOpt.focus();
        });
        pollModalEl.addEventListener('hidden.bs.modal', function() {
            if (pollReopenPostModal) {
                pollReopenPostModal = false;
                var postModalEl = document.getElementById('postModal');
                if (postModalEl) {
                    bootstrap.Modal.getOrCreateInstance(postModalEl).show();
                }
            }
        });
    }
});

function votePoll(pollId, optionIndex, btn) {
    if (!btn) return;
    if (!isLoggedIn) { showAuthModal(); return; }
    var container = document.getElementById('poll-' + pollId);
    if (!container || container.getAttribute('data-voting') === '1') return;
    container.setAttribute('data-voting', '1');

    postApiForm('vote.php', { poll_id: pollId, option_index: optionIndex })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        container.removeAttribute('data-voting');
        if (data.success) {
            var barColor = /^#[0-9a-fA-F]{6}$/.test(data.bar_color || '') ? data.bar_color : '#0d6efd';
            container.innerHTML = '';
            (data.options || []).forEach(function(opt, i) {
                var pct = data.total > 0 ? Math.round((data.counts[i] / data.total) * 100) : 0;
                var isMyVote = data.voted_index === i;
                var html = '<div class="poll-option mb-2 poll-result">';
                html += '<div class="poll-bar-bg"><div class="poll-bar-fill" style="width:' + pct + '%;background:' + barColor + ';"></div>';
                html += '<div class="poll-bar-label"><span>' + escapePollHtml(opt) + (isMyVote ? ' <i class="bi bi-check-circle-fill ms-1" style="font-size:12px;color:#0f172a;"></i>' : '') + '</span>';
                html += '<span class="poll-pct">' + pct + '%</span></div></div>';
                html += '<small class="text-muted">' + formatCompactCount(data.counts[i]) + ' votes</small></div>';
                container.innerHTML += html;
            });
            var totalEl = document.createElement('small');
            totalEl.className = 'text-muted';
            totalEl.textContent = formatCompactCount(data.total) + ' vote' + (data.total !== 1 ? 's' : '');
            container.appendChild(totalEl);
        } else if (data.error === 'already_voted') {
            pollNotify('You have already voted!', 'error');
        } else if (data.error === 'poll_expired') {
            pollNotify('Polling sudah berakhir.', 'error');
        } else if (data.error === 'login_required') {
            showAuthModal();
        } else {
            pollNotify(data.error || 'Vote failed', 'error');
        }
    })
    .catch(function() {
        container.removeAttribute('data-voting');
        pollNotify('Network error', 'error');
    });
}

// Attach poll vote click handlers via delegation
document.addEventListener('click', function(e) {
    var target = e.target.closest('.poll-votable');
    if (target) {
        var pollId = target.getAttribute('data-poll-id');
        var optIdx = target.getAttribute('data-option-index');
        if (pollId && optIdx !== null) {
            e.preventDefault();
            votePoll(parseInt(pollId), parseInt(optIdx), target);
        }
    }
});

document.addEventListener('input', function(e) {
    if (e.target && e.target.id === 'pollBarColor') {
        document.getElementById('pollColorLabel').textContent = e.target.value;
    }
});

function removeComposeImage() {
    document.getElementById('composeImagePreview').style.display = 'none';
    document.getElementById('composeImageUrl').value = '';
    document.getElementById('composeImageInput').value = '';
}
// ── Reset Password (onboarding 3 langkah) ──
var RESET_CSRF = typeof getCsrfToken === 'function' ? getCsrfToken() : (window.POSTQUILY_CSRF || '');

function resetShowError(step, msg) {
    var el = document.getElementById('resetMsg' + step);
    if (el) { el.style.display = 'block'; el.textContent = msg; }
}
function resetClearError(step) {
    var el = document.getElementById('resetMsg' + step);
    if (el) { el.style.display = 'none'; el.textContent = ''; }
}

function resetGoStep(step) {
    document.querySelectorAll('#resetPasswordView .reset-step').forEach(function(s) { s.classList.remove('active'); });
    var target = document.getElementById('resetStep' + step);
    if (target) target.classList.add('active');

    document.querySelectorAll('#resetPasswordView .step-indicator').forEach(function(ind) {
        var s = parseInt(ind.getAttribute('data-step'));
        ind.classList.remove('active', 'done');
        if (s === step) ind.classList.add('active');
        else if (s < step) ind.classList.add('done');
    });

    var successView = document.getElementById('resetSuccessView');
    if (successView) successView.style.display = 'none';

    if (step === 2) {
        var hint = document.getElementById('resetEmailHint');
        if (hint) hint.textContent = document.getElementById('resetEmail').value.trim();
        var codeInput = document.getElementById('resetCode');
        if (codeInput) codeInput.focus();
    } else if (step === 3) {
        var pw = document.getElementById('resetPassword');
        if (pw) pw.focus();
    } else if (step === 1) {
        var emailInput = document.getElementById('resetEmail');
        if (emailInput) emailInput.focus();
    }
}

function showResetPassword() {
    var authTabs = document.getElementById('authTabs');
    var resetView = document.getElementById('resetPasswordView');
    if (authTabs) authTabs.style.display = 'none';
    if (resetView) resetView.style.display = 'block';
    document.getElementById('resetEmail').value = '';
    document.getElementById('resetCode').value = '';
    document.getElementById('resetPassword').value = '';
    document.getElementById('resetPasswordConfirm').value = '';
    resetClearError(1); resetClearError(2); resetClearError(3);
    resetGoStep(1);
}

function hideResetPassword() {
    var authTabs = document.getElementById('authTabs');
    var resetView = document.getElementById('resetPasswordView');
    if (authTabs) authTabs.style.display = '';
    if (resetView) resetView.style.display = 'none';
    var successView = document.getElementById('resetSuccessView');
    if (successView) successView.style.display = 'none';
}

function resetRequestCode(fromResend) {
    var emailInput = document.getElementById('resetEmail');
    var email = emailInput ? emailInput.value.trim() : '';
    var errStep = fromResend ? 2 : 1;
    resetClearError(1);
    resetClearError(2);
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        resetShowError(errStep, 'Masukkan alamat email yang valid.');
        return;
    }
    var btn = document.getElementById('resetSendBtn');
    if (btn && !fromResend) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengirim...';
    }
    postApiForm('reset_password.php', { action: 'request', email: email }).then(function(r) { return r.json(); }).then(function(data) {
        if (btn && !fromResend) { btn.disabled = false; btn.innerHTML = 'Kirim Kode'; }
        if (data.success) {
            if (!fromResend) resetGoStep(2);
        } else {
            resetShowError(errStep, data.message || 'Terjadi kesalahan. Coba lagi.');
        }
    }).catch(function() {
        if (btn && !fromResend) { btn.disabled = false; btn.innerHTML = 'Kirim Kode'; }
        resetShowError(errStep, 'Koneksi gagal. Coba lagi.');
    });
}

function resetVerifyCode() {
    var email = document.getElementById('resetEmail').value.trim();
    var code = document.getElementById('resetCode').value.trim();
    resetClearError(2);
    resetClearError(3);
    if (!/^\d{6}$/.test(code)) {
        resetShowError(2, 'Masukkan kode 6 digit.');
        return;
    }
    postApiForm('reset_password.php', { action: 'verify', email: email, code: code }).then(function(r) { return r.json(); }).then(function(data) {
        if (data.success) {
            resetGoStep(3);
        } else {
            resetShowError(2, data.message || 'Kode salah.');
        }
    }).catch(function() {
        resetShowError(2, 'Koneksi gagal. Coba lagi.');
    });
}

function resetSavePassword() {
    var email = document.getElementById('resetEmail').value.trim();
    var code = document.getElementById('resetCode').value.trim();
    var pw = document.getElementById('resetPassword').value;
    var confirmPw = document.getElementById('resetPasswordConfirm').value;
    resetClearError(3);
    if (pw.length < 6) { resetShowError(3, 'Password minimal 6 karakter.'); return; }
    if (pw !== confirmPw) { resetShowError(3, 'Konfirmasi password tidak cocok.'); return; }
    postApiForm('reset_password.php', {
        action: 'reset',
        email: email,
        code: code,
        password: pw,
        confirm_password: confirmPw
    }).then(function(r) { return r.json(); }).then(function(data) {
        if (data.success) {
            document.querySelectorAll('#resetPasswordView .reset-step').forEach(function(s) { s.classList.remove('active'); });
            document.querySelectorAll('#resetPasswordView .step-indicator').forEach(function(ind) { ind.classList.add('done'); ind.classList.remove('active'); });
            var successView = document.getElementById('resetSuccessView');
            if (successView) {
                var msgEl = document.getElementById('resetSuccessMsg');
                if (msgEl) msgEl.textContent = data.message || '';
                successView.style.display = 'block';
            }
        } else {
            resetShowError(3, data.message || 'Gagal mengganti password.');
        }
    }).catch(function() {
        resetShowError(3, 'Koneksi gagal. Coba lagi.');
    });
}

// ---------------------------------------------------------------------------
// Register Stepper Timeline ("Join Postquily" Registration Flow)
// ---------------------------------------------------------------------------
window.regCurrentStep = 1;

window.regGoStep = function(targetStep) {
    targetStep = parseInt(targetStep, 10);
    if (isNaN(targetStep) || targetStep < 1 || targetStep > 3) return;

    // Hide all step panes, activate target pane
    document.querySelectorAll('.reg-step-pane').forEach(function(pane) {
        pane.classList.remove('active');
    });
    var targetPane = document.getElementById('regPane' + targetStep);
    if (targetPane) targetPane.classList.add('active');

    // Update progress bar
    var progressPct = ((targetStep - 1) / 2) * 100;
    var bar = document.getElementById('regTimelineBar');
    if (bar) bar.style.width = progressPct + '%';

    // Update timeline step nodes
    for (var i = 1; i <= 3; i++) {
        var node = document.getElementById('regStepNode' + i);
        if (!node) continue;
        node.classList.remove('active', 'done');
        if (i === targetStep) {
            node.classList.add('active');
        } else if (i < targetStep) {
            node.classList.add('done');
        }
    }

    window.regCurrentStep = targetStep;

    // Update summary preview on Step 3
    if (targetStep === 3) {
        var u = (document.getElementById('regUsername') ? document.getElementById('regUsername').value : '').trim();
        var e = (document.getElementById('regEmail') ? document.getElementById('regEmail').value : '').trim();
        var d = (document.getElementById('regDob') ? document.getElementById('regDob').value : '').trim();
        var sumU = document.getElementById('regSummaryUsername');
        var sumE = document.getElementById('regSummaryEmail');
        var sumD = document.getElementById('regSummaryDob');
        if (sumU) sumU.textContent = u ? '@' + u : '-';
        if (sumE) sumE.textContent = e || '-';
        if (sumD) sumD.textContent = d || '-';
    }
};

window.regNextStep = function(currentStep) {
    if (window.regValidateStep(currentStep)) {
        window.regGoStep(currentStep + 1);
    }
};

window.regPrevStep = function(currentStep) {
    window.regGoStep(currentStep - 1);
};

window.regTimelineGo = function(targetStep) {
    targetStep = parseInt(targetStep, 10);
    if (isNaN(targetStep) || targetStep < 1 || targetStep > 3) return;
    if (targetStep === window.regCurrentStep) return;

    // If moving forward, validate all preceding steps
    if (targetStep > window.regCurrentStep) {
        for (var s = window.regCurrentStep; s < targetStep; s++) {
            if (!window.regValidateStep(s)) {
                return;
            }
        }
    }
    window.regGoStep(targetStep);
};

window.regValidateStep = function(step) {
    var errBox = document.getElementById('regError' + step);
    var showErr = function(msg) {
        if (errBox) {
            errBox.textContent = msg;
            errBox.classList.remove('d-none');
        }
    };
    var clearErr = function() {
        if (errBox) {
            errBox.textContent = '';
            errBox.classList.add('d-none');
        }
    };

    clearErr();

    if (step === 1) {
        var uInp = document.getElementById('regUsername');
        var eInp = document.getElementById('regEmail');
        var uVal = (uInp ? uInp.value : '').trim();
        var eVal = (eInp ? eInp.value : '').trim();

        if (!uVal) {
            showErr('Username tidak boleh kosong.');
            if (uInp) uInp.focus();
            return false;
        }
        if (uVal.length > 10) {
            showErr('Username maksimal 10 karakter.');
            if (uInp) uInp.focus();
            return false;
        }
        if (!/^[a-zA-Z0-9_]+$/.test(uVal)) {
            showErr('Username hanya boleh berisi huruf, angka, dan garis bawah (_).');
            if (uInp) uInp.focus();
            return false;
        }
        if (!eVal) {
            showErr('Email tidak boleh kosong.');
            if (eInp) eInp.focus();
            return false;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(eVal)) {
            showErr('Format alamat email tidak valid.');
            if (eInp) eInp.focus();
            return false;
        }
        return true;
    }

    if (step === 2) {
        var pInp = document.getElementById('regPassword');
        var dInp = document.getElementById('regDob');
        var pVal = pInp ? pInp.value : '';
        var dVal = dInp ? dInp.value : '';

        if (!pVal) {
            showErr('Password tidak boleh kosong.');
            if (pInp) pInp.focus();
            return false;
        }
        if (pVal.length < 6) {
            showErr('Password minimal 6 karakter.');
            if (pInp) pInp.focus();
            return false;
        }
        if (!dVal) {
            showErr('Silakan pilih tahun kelahiran.');
            if (dInp) dInp.focus();
            return false;
        }
        return true;
    }

    if (step === 3) {
        var waOpt = document.getElementById('verifWaOpt');
        if (waOpt && waOpt.checked) {
            var phone = (document.getElementById('regPhoneInput') ? document.getElementById('regPhoneInput').value : '').trim();
            var otp = (document.getElementById('regWaOtpInput') ? document.getElementById('regWaOtpInput').value : '').trim();
            if (!phone || phone.replace(/\D/g, '').length < 9) {
                showErr('Nomor WhatsApp wajib diisi (minimal 9 digit).');
                return false;
            }
            if (!otp || otp.length !== 6 || !/^\d{6}$/.test(otp)) {
                showErr('Kode OTP WhatsApp harus berupa 6 digit angka.');
                return false;
            }
        }
        return true;
    }

    return true;
};

window.toggleRegPasswordVisibility = function() {
    var pInp = document.getElementById('regPassword');
    var icon = document.getElementById('regPwToggleIcon');
    if (!pInp) return;
    if (pInp.type === 'password') {
        pInp.type = 'text';
        if (icon) { icon.classList.remove('bi-eye'); icon.classList.add('bi-eye-slash'); }
    } else {
        pInp.type = 'password';
        if (icon) { icon.classList.remove('bi-eye-slash'); icon.classList.add('bi-eye'); }
    }
};

document.addEventListener('DOMContentLoaded', function() {
    var regForm = document.getElementById('regMainForm');
    if (regForm) {
        regForm.addEventListener('submit', function(e) {
            for (var s = 1; s <= 3; s++) {
                if (!window.regValidateStep(s)) {
                    e.preventDefault();
                    window.regGoStep(s);
                    return false;
                }
            }
        });
    }
});

var _bottomNavTimer = null;
var _bottomNavCleanupTimer = null;

function openBottomNavExpand() {
    var nav = document.getElementById('mobileBottomNav');
    var backdrop = document.getElementById('bottomNavBackdrop');
    var openBtn = document.getElementById('bottomNavOpenBtn');
    var drawer = document.getElementById('bottomNavDrawer');
    if (!nav || nav.classList.contains('is-expanded') || nav.classList.contains('is-expanding')) return;

    clearTimeout(_bottomNavTimer);
    clearTimeout(_bottomNavCleanupTimer);

    nav.classList.add('is-expanding');
    if (window.navigator && window.navigator.vibrate) {
        window.navigator.vibrate(12);
    }

    requestAnimationFrame(function() {
        nav.classList.add('is-expanded');
        if (backdrop) backdrop.classList.add('active');
        if (openBtn) openBtn.setAttribute('aria-expanded', 'true');
        if (drawer) drawer.setAttribute('aria-hidden', 'false');
    });

    _bottomNavCleanupTimer = setTimeout(function() {
        nav.classList.remove('is-expanding');
    }, 300);
}

function closeBottomNavExpand() {
    var nav = document.getElementById('mobileBottomNav');
    var backdrop = document.getElementById('bottomNavBackdrop');
    var openBtn = document.getElementById('bottomNavOpenBtn');
    var drawer = document.getElementById('bottomNavDrawer');
    if (!nav) return;

    clearTimeout(_bottomNavTimer);
    clearTimeout(_bottomNavCleanupTimer);

    nav.classList.remove('is-expanding');
    nav.classList.remove('is-expanded');
    if (backdrop) backdrop.classList.remove('active');
    if (openBtn) openBtn.setAttribute('aria-expanded', 'false');
    if (drawer) {
        drawer.setAttribute('aria-hidden', 'true');
        var scroller = drawer.querySelector('.bottom-nav-scroll');
        if (scroller) {
            setTimeout(function() {
                if (!nav.classList.contains('is-expanded')) scroller.scrollTop = 0;
            }, 360);
        }
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeBottomNavExpand();
});

document.addEventListener('show.bs.modal', function() {
    closeBottomNavExpand();
});

function pinPost(postId, btn) {
    if (!checkAuth()) return;
    if (btn && btn.disabled) return;
    if (btn) btn.disabled = true;
    postApiForm('pin_post.php', { post_id: postId })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) btn.disabled = false;
            if (data.success) {
                if (btn) {
                    var icon = btn.querySelector('i');
                    if (data.pinned) {
                        btn.classList.remove('text-muted');
                        btn.classList.add('text-primary');
                        if (icon) icon.className = 'bi bi-pin-angle-fill';
                        btn.title = 'Unpin dari Profil';
                    } else {
                        btn.classList.remove('text-primary');
                        btn.classList.add('text-muted');
                        if (icon) icon.className = 'bi bi-pin-angle';
                        btn.title = 'Pin ke Profil';
                    }
                }
                triggerNotif(data.pinned ? ('Post di-pin (' + data.count + '/' + data.limit + ')') : 'Pin post dilepas', 'info');
            } else {
                triggerNotif(data.error || 'Gagal pin post', 'error');
            }
        })
        .catch(function() {
            if (btn) btn.disabled = false;
            triggerNotif('Network error', 'error');
        });
}

function openEditPostModal(postId) {
    var contentEl = document.getElementById('post-content-' + postId);
    var modalEl = document.getElementById('editPostModal');
    if (!contentEl || !modalEl) return;
    document.getElementById('editPostIdInput').value = String(postId);
    document.getElementById('editPostContentInput').value = contentEl.getAttribute('data-raw-content') || contentEl.textContent || '';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function submitEditPost() {
    var postId = parseInt(document.getElementById('editPostIdInput').value || '0', 10);
    var content = document.getElementById('editPostContentInput').value || '';
    var btn = document.getElementById('saveEditPostBtn');
    if (!postId || (btn && btn.disabled)) return;
    if (btn) btn.disabled = true;
    postApiForm('edit_post.php', { post_id: postId, content: content })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) btn.disabled = false;
            if (data.success) {
                var contentEl = document.getElementById('post-content-' + postId);
                if (contentEl) {
                    contentEl.setAttribute('data-raw-content', data.content || '');
                    if (data.rendered_html !== undefined) {
                        contentEl.innerHTML = data.rendered_html;
                    } else {
                        contentEl.textContent = data.content || '';
                    }
                }
                var modalEl = document.getElementById('editPostModal');
                var inst = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                if (inst) inst.hide();
                triggerNotif('Post berhasil diperbarui', 'info');
            } else {
                triggerNotif(data.error || 'Gagal mengedit post', 'error');
            }
        })
        .catch(function() {
            if (btn) btn.disabled = false;
            triggerNotif('Network error', 'error');
        });
}

window.pqValidateImageFile = function(file, allowedMimes) {
    var mimes = allowedMimes || ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!file || !file.name) {
        return Promise.resolve({ valid: false, error: 'File tidak valid.' });
    }
    var name = String(file.name);
    var parts = name.split('.');
    if (parts.length < 2) {
        return Promise.resolve({ valid: false, error: 'File harus memiliki ekstensi gambar (JPG, PNG, GIF, WebP).' });
    }
    var ext = parts.pop().toLowerCase();
    var extMime = { jpg: 'image/jpeg', jpeg: 'image/jpeg', jfif: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp' };
    var dangerExt = /^(php\d*|pht|phtml|phar|phps|shtml|cgi|pl|py|rb|sh|bash|exe|bat|cmd|dll|jsp|asp|aspx|svg|html?|xhtml|js|mjs|htaccess)$/i;
    if (!extMime[ext] || mimes.indexOf(extMime[ext]) === -1) {
        return Promise.resolve({ valid: false, error: 'Ekstensi file "' + ext + '" tidak diizinkan. Gunakan JPG, PNG, GIF, atau WebP.' });
    }
    for (var i = 0; i < parts.length; i++) {
        if (dangerExt.test(parts[i].trim())) {
            return Promise.resolve({ valid: false, error: 'Nama file mengandung ekstensi berbahaya dan ditolak.' });
        }
    }
    if (typeof file.slice !== 'function' || typeof FileReader !== 'function') {
        return Promise.resolve({ valid: true, error: '' });
    }
    return new Promise(function(resolve) {
        var reader = new FileReader();
        reader.onload = function() {
            var buf = new Uint8Array(reader.result || new ArrayBuffer(0));
            var detected = '';
            if (buf.length >= 3 && buf[0] === 0xFF && buf[1] === 0xD8 && buf[2] === 0xFF) {
                detected = 'image/jpeg';
            } else if (buf.length >= 8 && buf[0] === 0x89 && buf[1] === 0x50 && buf[2] === 0x4E && buf[3] === 0x47 && buf[4] === 0x0D && buf[5] === 0x0A && buf[6] === 0x1A && buf[7] === 0x0A) {
                detected = 'image/png';
            } else if (buf.length >= 6 && buf[0] === 0x47 && buf[1] === 0x49 && buf[2] === 0x46 && buf[3] === 0x38 && (buf[4] === 0x37 || buf[4] === 0x39) && buf[5] === 0x61) {
                detected = 'image/gif';
            } else if (buf.length >= 12 && buf[0] === 0x52 && buf[1] === 0x49 && buf[2] === 0x46 && buf[3] === 0x46 && buf[8] === 0x57 && buf[9] === 0x45 && buf[10] === 0x42 && buf[11] === 0x50) {
                detected = 'image/webp';
            }
            if (!detected || detected !== extMime[ext]) {
                resolve({ valid: false, error: 'Isi file bukan gambar ' + ext.toUpperCase() + ' asli.' });
                return;
            }
            resolve({ valid: true, error: '' });
        };
        reader.onerror = function() {
            resolve({ valid: false, error: 'Gagal membaca isi file gambar.' });
        };
        reader.readAsArrayBuffer(file.slice(0, 16));
    });
};

function previewSelectedPostImages(input, labelId, maxImages) {
    var lbl = document.getElementById(labelId);
    var files = input && input.files ? Array.from(input.files) : [];
    if (files.length > maxImages) {
        triggerNotif('Paket kamu maksimal ' + maxImages + ' gambar per post.', 'error');
        input.value = '';
        if (lbl) lbl.textContent = '';
        return;
    }
    if (!files.length) {
        if (lbl) lbl.textContent = '';
        return;
    }
    Promise.all(files.map(function(f) { return window.pqValidateImageFile(f); })).then(function(checks) {
        for (var i = 0; i < checks.length; i++) {
            if (!checks[i].valid) {
                triggerNotif(checks[i].error || 'File gambar tidak valid.', 'error');
                input.value = '';
                if (lbl) lbl.textContent = '';
                return;
            }
        }
        if (lbl) {
            lbl.textContent = files.length === 1 ? files[0].name : (files.length + ' gambar dipilih');
        }
    });
}

function addThreadPartRow(containerId, maxTotalParts, charLimit) {
    var container = document.getElementById(containerId);
    if (!container) return;
    var currentExtra = container.querySelectorAll('.thread-part-row').length;
    if (maxTotalParts > 0 && (currentExtra + 1) >= maxTotalParts) {
        triggerNotif('Maksimal ' + maxTotalParts + ' utas Berantai untuk paket kamu.', 'error');
        return;
    }
    var partNum = currentExtra + 2;
    var row = document.createElement('div');
    row.className = 'thread-part-row position-relative border rounded-4 p-2 bg-light';

    var hdr = document.createElement('div');
    hdr.className = 'd-flex align-items-center justify-content-between mb-1';
    var badge = document.createElement('span');
    badge.className = 'small fw-bold text-primary';
    badge.textContent = 'Utas #' + partNum;
    var rm = document.createElement('button');
    rm.type = 'button';
    rm.className = 'btn btn-sm btn-link text-danger p-0';
    rm.innerHTML = '&times; Hapus';
    rm.onclick = function() { row.remove(); };
    hdr.appendChild(badge);
    hdr.appendChild(rm);

    var ta = document.createElement('textarea');
    ta.name = 'thread_parts[]';
    ta.className = 'form-control form-control-sm border-0 bg-white rounded-3';
    ta.rows = 2;
    ta.maxLength = charLimit || 500;
    ta.placeholder = 'Lanjutan utas #' + partNum + '...';

    row.appendChild(hdr);
    row.appendChild(ta);
    container.appendChild(row);
    ta.focus();
}

document.addEventListener('input', function(e) {
    if (e.target && e.target.classList && e.target.classList.contains('js-post-char-input')) {
        var targetId = e.target.getAttribute('data-counter-target');
        var el = targetId ? document.getElementById(targetId) : null;
        var max = parseInt(e.target.getAttribute('maxlength') || '500', 10);
        if (el) {
            el.textContent = e.target.value.length + ' / ' + max.toLocaleString('en-US');
        }
    }
});

document.addEventListener('click', function(e) {
    var img = e.target && e.target.closest ? e.target.closest('.js-post-lightbox-img') : null;
    if (img) {
        var lbModal = document.getElementById('imageLightboxModal');
        var lbImg = document.getElementById('lightboxPreviewImg');
        if (lbModal && lbImg) {
            lbImg.src = img.src;
            bootstrap.Modal.getOrCreateInstance(lbModal).show();
        }
    }
});

// ── Discord-Style Profile Hover Popover (Desktop / PC Only on Home Feed) ──
(function () {
    function isDesktopPc() {
        if (window.innerWidth < 1024) return false;
        if (!window.matchMedia) return true;
        return window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    }

    var popover = null;
    var hoverTimer = null;
    var hideTimer = null;
    var currentUsername = null;
    var activeTrigger = null;
    var cache = {};

    function isFeedAvailable() {
        return !!document.getElementById('feed-container');
    }

    function getPopoverEl() {
        if (!popover) {
            popover = document.createElement('div');
            popover.id = 'discordProfilePopover';
            popover.className = 'discord-profile-popover';
            document.body.appendChild(popover);

            popover.addEventListener('mouseenter', function () {
                cancelHide();
            });
            popover.addEventListener('mouseleave', function () {
                scheduleHide();
            });
        }
        return popover;
    }

    function clearTimers() {
        if (hoverTimer) { clearTimeout(hoverTimer); hoverTimer = null; }
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
    }

    function cancelHide() {
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
    }

    function scheduleHide() {
        clearTimers();
        hideTimer = setTimeout(function () {
            hidePopover();
        }, 250);
    }

    function hidePopover() {
        clearTimers();
        if (popover) {
            popover.classList.remove('active');
        }
        currentUsername = null;
        activeTrigger = null;
    }

    function positionPopover(trigger) {
        if (!popover || !trigger) return;
        var rect = trigger.getBoundingClientRect();
        var popWidth = 320;
        var popHeight = popover.offsetHeight || 320;

        // Preferred placement: to the right of the avatar
        var left = rect.right + 12;
        var top = rect.top - 8;

        // If overflows right edge, place to the left of avatar
        if (left + popWidth > window.innerWidth - 16) {
            left = rect.left - popWidth - 12;
        }

        // Clamp inside screen bounds horizontally
        if (left < 16) {
            left = Math.max(16, rect.left);
        }
        if (left + popWidth > window.innerWidth - 16) {
            left = window.innerWidth - popWidth - 16;
        }

        // Clamp inside screen bounds vertically
        if (top + popHeight > window.innerHeight - 16) {
            top = window.innerHeight - popHeight - 16;
        }
        if (top < 16) {
            top = 16;
        }

        popover.style.left = Math.round(left) + 'px';
        popover.style.top = Math.round(top) + 'px';
    }

    function getSkeletonHtml() {
        return '<div class="dhc-card dhc-skeleton">' +
            '<div class="dhc-skel-banner"></div>' +
            '<div class="dhc-skel-avatar"></div>' +
            '<div style="padding:10px 14px 14px;">' +
                '<div class="dhc-skel-line" style="width:55%;height:16px;"></div>' +
                '<div class="dhc-skel-line" style="width:40%;height:10px;"></div>' +
                '<div class="dhc-skel-line" style="width:100%;height:45px;margin-top:10px;border-radius:10px;"></div>' +
                '<div class="dhc-skel-line" style="width:100%;height:38px;margin-top:8px;border-radius:10px;"></div>' +
            '</div>' +
        '</div>';
    }

    function showPopover(trigger, username) {
        if (!isDesktopPc() || !isFeedAvailable()) return;
        currentUsername = username;
        activeTrigger = trigger;
        var el = getPopoverEl();

        if (cache[username]) {
            el.innerHTML = cache[username];
            positionPopover(trigger);
            el.classList.add('active');
        } else {
            el.innerHTML = getSkeletonHtml();
            positionPopover(trigger);
            el.classList.add('active');

            var apiBase = window.API_PATH || '/api/';
            fetch(apiBase + 'user_popover.php?u=' + encodeURIComponent(username))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.success && data.html) {
                        cache[username] = data.html;
                        if (currentUsername === username && el.classList.contains('active')) {
                            el.innerHTML = data.html;
                            positionPopover(activeTrigger || trigger);
                        }
                    } else if (currentUsername === username) {
                        hidePopover();
                    }
                })
                .catch(function () {
                    if (currentUsername === username) hidePopover();
                });
        }
    }

    document.addEventListener('mouseover', function (e) {
        if (!isDesktopPc() || !isFeedAvailable()) return;
        var trigger = e.target.closest('.user-avatar-popover-trigger');
        if (!trigger) return;

        var username = trigger.getAttribute('data-popover-username');
        if (!username) return;

        cancelHide();
        if (currentUsername === username && popover && popover.classList.contains('active')) {
            return;
        }

        clearTimers();
        hoverTimer = setTimeout(function () {
            showPopover(trigger, username);
        }, 220);
    });

    document.addEventListener('mouseout', function (e) {
        if (!isDesktopPc() || !isFeedAvailable()) return;
        var trigger = e.target.closest('.user-avatar-popover-trigger');
        if (!trigger) return;

        var related = e.relatedTarget;
        if (related && trigger.contains(related)) return;

        scheduleHide();
    });

    window.addEventListener('scroll', function () {
        if (popover && popover.classList.contains('active')) {
            hidePopover();
        }
    }, { passive: true });

    window.addEventListener('resize', function () {
        if (popover && popover.classList.contains('active')) {
            if (!isDesktopPc() || !isFeedAvailable()) {
                hidePopover();
            } else if (activeTrigger) {
                positionPopover(activeTrigger);
            }
        }
    });
})();

// Q&A (Tanya Jawab) Interactions
window.openQaAnswerSection = function(postId) {
    if (typeof checkAuth === 'function' && !checkAuth()) return;
    var section = document.getElementById('comments-post-' + postId);
    if (section && section.style.display === 'none') {
        section.style.display = 'block';
    }
    setTimeout(function() {
        var input = document.getElementById('qa-input-' + postId);
        if (input) {
            input.focus();
            input.scrollIntoView({ behavior: 'smooth', block: 'center' });
            input.style.boxShadow = '0 0 0 3px rgba(124, 58, 237, 0.25)';
            input.style.borderColor = '#7c3aed';
            setTimeout(function() {
                input.style.boxShadow = '';
                input.style.borderColor = '';
            }, 1800);
        }
    }, 120);
};

window.toggleQaPostStatus = function(postId, newStatus) {
    if (typeof checkAuth === 'function' && !checkAuth()) return;
    postApiForm('qa_action.php', { action: 'toggle_status', post_id: postId, status: newStatus })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data && data.success) {
                if (typeof notyf !== 'undefined') {
                    notyf.success(data.message || 'Status pertanyaan diperbarui!');
                }
                setTimeout(function() { window.location.reload(); }, 600);
            } else {
                var msg = (data && data.message) ? data.message : 'Gagal memperbarui status pertanyaan.';
                if (typeof notyf !== 'undefined') { notyf.error(msg); }
                else { alert(msg); }
            }
        })
        .catch(function() {
            if (typeof notyf !== 'undefined') notyf.error('Terjadi kesalahan jaringan.');
        });
};

window.toggleQaSolution = function(postId, commentId, isSolution) {
    if (typeof checkAuth === 'function' && !checkAuth()) return;
    postApiForm('qa_action.php', { action: 'mark_solution', post_id: postId, comment_id: commentId, is_solution: isSolution })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data && data.success) {
                if (typeof notyf !== 'undefined') {
                    notyf.success(data.message || 'Solusi berhasil diperbarui!');
                }
                setTimeout(function() { window.location.reload(); }, 600);
            } else {
                var msg = (data && data.message) ? data.message : 'Gagal menandai solusi.';
                if (typeof notyf !== 'undefined') { notyf.error(msg); }
                else { alert(msg); }
            }
        })
        .catch(function() {
            if (typeof notyf !== 'undefined') notyf.error('Terjadi kesalahan jaringan.');
        });
};

