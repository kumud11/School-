/**
 * LMS Main JavaScript
 */

document.addEventListener('DOMContentLoaded', function() {
    // Auto-dismiss alerts after 5 seconds
    setTimeout(function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);

    // Confirm delete actions
    document.querySelectorAll('form[onsubmit*="confirm"]').forEach(function(form) {
        form.addEventListener('submit', function(e) {
            const confirmText = this.getAttribute('onsubmit');
            if (!confirm(confirmText.match(/confirm\('(.+?)'\)/)?.[1] || 'Are you sure?')) {
                e.preventDefault();
            }
        });
    });

    // Sidebar toggle for mobile
    const sidebar = document.getElementById('sidebar');
    const sidebarCollapse = document.getElementById('sidebarCollapse');
    
    if (sidebarCollapse) {
        sidebarCollapse.addEventListener('click', function() {
            sidebar.classList.toggle('active');
        });
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 768) {
            if (!sidebar.contains(e.target) && !sidebarCollapse.contains(e.target)) {
                sidebar.classList.remove('active');
            }
        }
    });

    // Touch feedback for smart boards
    document.querySelectorAll('.btn, .card, .subject-card').forEach(function(el) {
        el.addEventListener('touchstart', function() {
            this.style.opacity = '0.8';
        });
        el.addEventListener('touchend', function() {
            this.style.opacity = '1';
        });
    });

    // Auto-refresh dashboard (every 30 seconds)
    if (window.location.pathname.includes('dashboard.php')) {
        setInterval(function() {
            // Only refresh if tab is visible
            if (!document.hidden) {
                // Update stats without full reload
                fetch('admin/api_stats.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Update stat cards if needed
                            console.log('Stats updated');
                        }
                    })
                    .catch(err => console.log('Stats update failed:', err));
            }
        }, 30000);
    }
});

// Utility: Confirm action
function confirmAction(message) {
    return confirm(message || 'Are you sure you want to proceed?');
}
