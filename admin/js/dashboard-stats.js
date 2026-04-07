/**
 * Admin Dashboard Live Stats
 * Polls /admin/api/dashboard_stats.php and updates counters without reloading.
 */

(function() {
    'use strict';

    const ids = {
        totalPatients: 'statTotalPatients',
        totalDoctors: 'statTotalDoctors',
        appointmentsToday: 'statAppointmentsToday',
        lowStockMedicines: 'statLowStockMedicines',
        pharmacyItems: 'statPharmacyItems'
    };

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = String(value);
    }

    async function refreshDashboardStats() {
        try {
            const res = await fetch('api/dashboard_stats.php', { cache: 'no-store' });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const payload = await res.json();
            if (!payload || !payload.success || !payload.data) return;

            setText(ids.totalPatients, payload.data.totalPatients);
            setText(ids.totalDoctors, payload.data.totalDoctors);
            setText(ids.pharmacyItems, payload.data.pharmacyItems);
            setText(ids.appointmentsToday, payload.data.appointmentsToday);
            setText(ids.lowStockMedicines, payload.data.lowStockMedicines);
        } catch (e) {
            // Keep silent to avoid console spam; you can uncomment for debugging:
            // console.warn('Dashboard stats refresh failed:', e);
        }
    }

    // Initial refresh + polling every 15 seconds
    function init() {
        refreshDashboardStats();
        setInterval(refreshDashboardStats, 15000);

        // Also refresh when returning focus to the tab
        window.addEventListener('focus', refreshDashboardStats);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Expose for manual testing in console
    window.refreshDashboardStats = refreshDashboardStats;
})();

