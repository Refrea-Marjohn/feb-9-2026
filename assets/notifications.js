function toggleNotifications() {
    const panel = document.getElementById('notificationPanel');
    if (!panel) {
        return;
    }
    panel.classList.toggle('active');
}

document.addEventListener('DOMContentLoaded', () => {
    const button = document.querySelector('.notification-button');
    const panel = document.getElementById('notificationPanel');

    if (!button || !panel) {
        return;
    }

    const getBadgeCount = () => {
        const badge = button.querySelector('.notification-badge');
        const raw = badge ? badge.textContent.trim() : '0';
        const count = parseInt(raw, 10);
        return Number.isFinite(count) ? count : 0;
    };

    const setBadgeCount = (count) => {
        const safeCount = Math.max(0, count);
        let badge = button.querySelector('.notification-badge');

        if (safeCount === 0) {
            if (badge) {
                badge.remove();
            }
            return;
        }

        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'notification-badge';
            button.appendChild(badge);
        }

        badge.textContent = safeCount;
    };

    const markItemReadUI = (item) => {
        if (!item) {
            return;
        }
        item.classList.add('is-read');
        item.classList.remove('is-unread');
        const markButton = item.querySelector('.notification-item-mark');
        if (markButton) {
            markButton.remove();
        }
    };

    const markAllReadUI = () => {
        panel.querySelectorAll('.notification-item').forEach(markItemReadUI);
    };

    const sendAction = async (payload) => {
        const body = new URLSearchParams({
            ...payload,
            ajax: '1'
        });

        const response = await fetch('notifications.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body
        });

        if (!response.ok) {
            return { success: false };
        }

        try {
            return await response.json();
        } catch (error) {
            return { success: false };
        }
    };

    button.addEventListener('click', (event) => {
        event.stopPropagation();
        toggleNotifications();
    });

    document.addEventListener('click', (event) => {
        if (!button.contains(event.target) && !panel.contains(event.target)) {
            panel.classList.remove('active');
        }
    });

    panel.addEventListener('click', (event) => {
        event.stopPropagation();
    });

    const markAllButton = panel.querySelector('.notification-mark-btn');
    if (markAllButton) {
        markAllButton.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();

            const result = await sendAction({ action: 'mark_all_read' });
            if (!result.success) {
                return;
            }

            markAllReadUI();
            setBadgeCount(0);
        });
    }

    panel.addEventListener('click', async (event) => {
        const markButton = event.target.closest('.notification-item-mark');
        if (!markButton) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const item = markButton.closest('.notification-item');
        const notificationId = item ? item.dataset.notificationId : '';
        if (!notificationId) {
            return;
        }

        const result = await sendAction({
            action: 'mark_one_read',
            notification_id: notificationId
        });

        if (!result.success) {
            return;
        }

        markItemReadUI(item);
        const currentCount = getBadgeCount();
        setBadgeCount(currentCount - 1);
    });
});
