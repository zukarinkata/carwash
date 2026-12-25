    </main>
    <footer class="main-footer">
        <small> Designed by <span class="name">J.Na<i class="fa-regular fa-copyright"></i></span></small>
    </footer>
    <script src="<?= BASE_URL ?>/assets/js/main.js"></script>
    <?php if (function_exists('isLoggedIn') && isLoggedIn()): ?>
    <style>
    .notification-container { position: relative; display: inline-flex; }
    .notification-bell {
        background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.09);
        cursor: pointer; position: relative;
        font-size: 1rem; color: #e8eef7; width: 38px; height: 38px;
        border-radius: 10px; transition: background 0.2s, color 0.2s;
        display: inline-flex; align-items: center; justify-content: center;
    }
    .notification-bell:hover { background: rgba(249,115,22,0.18); color: #fdba74; border-color: rgba(249,115,22,0.35); }
    .notification-badge {
        position: absolute; top: -3px; right: -3px;
        background: #ea580c; color: #fff; font-size: 0.62rem; font-weight: 700;
        min-width: 17px; height: 17px; line-height: 17px; text-align: center;
        border-radius: 9px; padding: 0 4px; border: 2px solid #101b33;
    }
    .notification-dropdown {
        display: none; position: absolute; top: calc(100% + 8px); left: 0;
        width: 380px; max-height: 420px; overflow-y: auto;
        background: #17233e; border: 1px solid #263659;
        border-radius: 12px; box-shadow: 0 16px 40px rgba(0,0,0,0.55);
        z-index: 2200; color: #e6ecf7;
    }
    .notification-dropdown.show { display: block; }
    .notification-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 10px 14px; border-bottom: 1px solid #263659;
        position: sticky; top: 0; background: #17233e;
    }
    .notification-header strong { font-size: 0.9rem; }
    .notification-mark-all {
        background: none; border: none; color: var(--primary, #f97316);
        cursor: pointer; font-size: 0.8rem; font-weight: 600;
    }
    .notification-mark-all:hover { text-decoration: underline; }
    .notification-list { padding: 0; margin: 0; list-style: none; }
    .notification-item {
        display: flex; gap: 10px; padding: 10px 14px;
        border-bottom: 1px solid rgba(255,255,255,0.05);
        cursor: pointer; transition: background 0.15s;
    }
    .notification-item:hover { background: #1c2a49; }
    .notification-item.unread { background: rgba(249,115,22,0.08); }
    .notification-item.unread:hover { background: rgba(249,115,22,0.14); }
    .notification-icon {
        width: 36px; height: 36px; border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1rem; flex-shrink: 0;
    }
    .notification-icon.booking { background: rgba(59,130,246,0.18); color: #60a5fa; }
    .notification-icon.booking_cancel { background: rgba(248,113,113,0.16); color: #f87171; }
    .notification-icon.payment { background: rgba(52,211,153,0.14); color: #34d399; }
    .notification-icon.info { background: rgba(167,139,250,0.16); color: #a78bfa; }
    .notification-body { flex: 1; min-width: 0; }
    .notification-title { font-size: 0.82rem; font-weight: 600; margin-bottom: 2px; }
    .notification-text { font-size: 0.75rem; color: #a9b7cf; white-space: pre-line; line-height: 1.4; }
    .notification-time { font-size: 0.7rem; color: #7c8db0; margin-top: 2px; }
    .notification-empty { padding: 2rem; text-align: center; color: #7c8db0; font-size: 0.85rem; }
    </style>
    <script>
    (function () {
        const notifApi = '<?= BASE_URL ?>/api_notifications.php';
        let notifRunning = false;

        async function fetchNotifications() {
            if (notifRunning || document.hidden) return;
            notifRunning = true;
            try {
                const res = await fetch(notifApi + '?action=list', { credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json();
                if (!data.ok) return;
                const badge = document.getElementById('notificationBadge');
                const list = document.getElementById('notificationList');
                if (!badge || !list) return;

                if (data.unread > 0) {
                    badge.textContent = data.unread;
                    badge.style.display = 'block';
                } else {
                    badge.style.display = 'none';
                }

                if (data.notifications.length === 0) {
                    list.innerHTML = '<div class="notification-empty">نوتیفیکیشن جدیدی وجود ندارد</div>';
                    return;
                }

                const icons = { booking: '📅', booking_cancel: '❌', payment: '💰', info: 'ℹ️' };
                list.innerHTML = data.notifications.map(n => {
                    const icon = icons[n.type] || '🔔';
                    const cls = n.is_read == 0 ? 'unread' : '';
                    const timeAgo = timeSince(new Date(n.created_at));
                    return '<div class="notification-item ' + cls + '" data-id="' + n.id + '" data-link="' + (n.link || '') + '">'
                        + '<div class="notification-icon ' + n.type + '">' + icon + '</div>'
                        + '<div class="notification-body">'
                        + '<div class="notification-title">' + escHtml(n.title) + '</div>'
                        + (n.body ? '<div class="notification-text">' + escHtml(n.body) + '</div>' : '')
                        + '<div class="notification-time">' + timeAgo + '</div>'
                        + '</div></div>';
                }).join('');
            } catch (e) {}
            notifRunning = false;
        }

        function escHtml(s) {
            const d = document.createElement('div');
            d.textContent = s || '';
            return d.innerHTML;
        }

        function timeSince(date) {
            const seconds = Math.floor((new Date() - date) / 1000);
            if (seconds < 60) return 'همین الان';
            const minutes = Math.floor(seconds / 60);
            if (minutes < 60) return minutes + ' دقیقه پیش';
            const hours = Math.floor(minutes / 60);
            if (hours < 24) return hours + ' ساعت پیش';
            const days = Math.floor(hours / 24);
            return days + ' روز پیش';
        }

        document.addEventListener('DOMContentLoaded', function () {
            const bell = document.getElementById('notificationBell');
            const dropdown = document.getElementById('notificationDropdown');
            if (!bell || !dropdown) return;

            bell.addEventListener('click', function (e) {
                e.stopPropagation();
                var isOpen = !dropdown.classList.contains('show');
                dropdown.classList.toggle('show', isOpen);
                bell.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                if (isOpen) {
                    fetchNotifications();
                }
            });

            document.addEventListener('click', function (e) {
                if (!dropdown.contains(e.target) && e.target !== bell && !bell.contains(e.target)) {
                    dropdown.classList.remove('show');
                    bell.setAttribute('aria-expanded', 'false');
                }
            });

            document.getElementById('markAllRead')?.addEventListener('click', async function () {
                await fetch(notifApi + '?action=mark_all_read', { method: 'POST', credentials: 'same-origin' });
                fetchNotifications();
            });

            document.getElementById('notificationList')?.addEventListener('click', async function (e) {
                const item = e.target.closest('.notification-item');
                if (!item) return;
                const id = item.dataset.id;
                const link = item.dataset.link;
                if (id) {
                    await fetch(notifApi + '?action=mark_read', {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'id=' + id
                    });
                }
                if (link) {
                    window.location.href = '<?= BASE_URL ?>/' + link;
                }
                fetchNotifications();
            });

            fetchNotifications();
            setInterval(fetchNotifications, 10000);
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) fetchNotifications();
            });
        });

        // Telegram poller
        const runnerEndpoint = '<?= BASE_URL ?>/api_telegram_runner.php';
        const pollEndpoint = '<?= BASE_URL ?>/api_telegram_poll.php';
        const intervalMs = 6000;
        let running = false;
        let workerAvailable = false;

        async function pollTelegram() {
            if (workerAvailable) return;
            if (running || document.hidden) return;
            running = true;
            try {
                await fetch(pollEndpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            } catch (error) {}
            finally { running = false; }
        }

        async function startTelegramWorker() {
            try {
                const response = await fetch(runnerEndpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await response.json();
                workerAvailable = Boolean(data && data.enabled && data.ok && data.status && data.status.running);
            } catch (error) { workerAvailable = false; }
            if (!workerAvailable) pollTelegram();
        }

        setTimeout(startTelegramWorker, 1500);
        setInterval(startTelegramWorker, 60000);
        setInterval(pollTelegram, intervalMs);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) startTelegramWorker(); });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
