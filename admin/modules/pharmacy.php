<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();

$conn = getDBConnection();

// Pharmacy stats for badges (from medicines table)
$totalMedicines = 0;
$lowStockCount = 0;
$expiringCount = 0;
$expiredCount = 0;
try {
    $totalMedicines = $conn->query("SELECT COUNT(*) as count FROM medicines")->fetch_assoc()['count'] ?? 0;
    $lowStockCount = $conn->query("SELECT COUNT(*) as count FROM medicines WHERE stock_qty <= reorder_level")->fetch_assoc()['count'] ?? 0;
    $expiringCount = $conn->query("SELECT COUNT(*) as count FROM medicines WHERE expiry_date IS NOT NULL AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetch_assoc()['count'] ?? 0;
    $expiredCount = $conn->query("SELECT COUNT(*) as count FROM medicines WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE()")->fetch_assoc()['count'] ?? 0;
} catch (Exception $e) {
    // ignore
}

// Keep connection open for queries in tabs - will be closed at end
?>
<!-- Pharmacy Module - Compact 3x2 Grid Layout -->
<style>
    .pharmacy-container {
        height: 100vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        position: relative;
        padding: var(--spacing-xl);
        background: var(--bg-primary);
        z-index: 1;
        pointer-events: auto;
    }
    
    /* Remove any blocking overlays or pseudo-elements */
    .pharmacy-container::before,
    .pharmacy-container::after {
        display: none;
        pointer-events: none;
    }
    
    .pharmacy-header {
        text-align: center;
        margin-bottom: var(--spacing-xl);
        flex-shrink: 0;
    }
    
    .pharmacy-header h1 {
        color: var(--text-primary);
        font-size: 1.75rem;
        margin: 0 0 var(--spacing-xs) 0;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: var(--spacing-md);
    }
    
    .pharmacy-header p {
        color: var(--text-muted);
        margin: 0;
        font-size: 0.95rem;
    }
    
    /* Module Cards Grid - 3x2 */
    .pharmacy-modules-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        grid-template-rows: repeat(2, 1fr);
        gap: var(--spacing-lg);
        flex: 1;
        min-height: 0;
        padding: 0;
        position: relative;
        z-index: 1;
        pointer-events: auto !important;
    }
    
    /* Remove any pseudo-elements that might block clicks */
    .pharmacy-modules-grid::before,
    .pharmacy-modules-grid::after {
        display: none !important;
        pointer-events: none !important;
    }
    
    .pharmacy-module-card,
    .pharmacy-card {
        background: var(--bg-card);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-lg);
        padding: var(--spacing-xl);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        cursor: pointer;
        transition: all var(--transition-normal);
        position: relative;
        z-index: 10;
        overflow: hidden;
        box-shadow: var(--shadow-md);
        pointer-events: auto;
        user-select: none;
        -webkit-user-select: none;
        /* Button reset styles */
        font-family: inherit;
        font-size: inherit;
        color: inherit;
        text-decoration: none;
        outline: none;
    }
    
    /* Ensure button cards work like divs but are clickable */
    button.pharmacy-module-card,
    button.pharmacy-card {
        width: 100%;
        height: 100%;
        border: 1px solid rgba(255, 255, 255, 0.05);
        background: var(--bg-card);
    }
    
    button.pharmacy-module-card:focus,
    button.pharmacy-card:focus {
        outline: 2px solid var(--accent-primary);
        outline-offset: 2px;
    }
    
    /* Remove any blocking pseudo-elements */
    .pharmacy-module-card::before,
    .pharmacy-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--accent-primary);
        transform: scaleX(0);
        transition: transform var(--transition-normal);
        z-index: -1;
        pointer-events: none;
    }
    
    .pharmacy-module-card::after,
    .pharmacy-card::after {
        display: none;
        pointer-events: none;
    }
    
    .pharmacy-module-card:hover,
    .pharmacy-card:hover {
        transform: translateY(-4px);
        border-color: rgba(59, 130, 246, 0.3);
        box-shadow: var(--shadow-lg);
    }
    
    .pharmacy-module-card:hover::before,
    .pharmacy-card:hover::before {
        transform: scaleX(1);
    }
    
    /* Child elements should not block clicks on button cards */
    button.pharmacy-module-card *,
    button.pharmacy-card * {
        pointer-events: none;
    }
    
    /* Ensure button cards are always clickable */
    button.pharmacy-module-card,
    button.pharmacy-card {
        pointer-events: auto;
        cursor: pointer;
    }
    
    .pharmacy-module-icon {
        width: 64px;
        height: 64px;
        border-radius: var(--radius-md);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        color: white;
        margin-bottom: var(--spacing-md);
        background: linear-gradient(135deg, var(--accent-primary), #4f46e5);
    }
    
    .pharmacy-module-card:nth-child(1) .pharmacy-module-icon { background: linear-gradient(135deg, #3b82f6, #2563eb); }
    .pharmacy-module-card:nth-child(2) .pharmacy-module-icon { background: linear-gradient(135deg, #10b981, #059669); }
    .pharmacy-module-card:nth-child(3) .pharmacy-module-icon { background: linear-gradient(135deg, #8b5cf6, #7c3aed); }
    .pharmacy-module-card:nth-child(4) .pharmacy-module-icon { background: linear-gradient(135deg, #f59e0b, #d97706); }
    .pharmacy-module-card:nth-child(5) .pharmacy-module-icon { background: linear-gradient(135deg, #ef4444, #dc2626); }
    .pharmacy-module-card:nth-child(6) .pharmacy-module-icon { background: linear-gradient(135deg, #06b6d4, #0891b2); }
    
    .pharmacy-module-title {
        color: var(--text-primary);
        font-size: 1.1rem;
        font-weight: 600;
        margin: 0 0 var(--spacing-xs) 0;
    }
    
    .pharmacy-module-desc {
        color: var(--text-muted);
        font-size: 0.85rem;
        margin: 0;
    }
    
    .pharmacy-module-badge {
        position: absolute;
        top: var(--spacing-md);
        right: var(--spacing-md);
        background: var(--status-danger);
        color: white;
        padding: 0.25rem 0.5rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
        font-weight: 600;
    }
    
    /* Unified Pharmacy Modal */
    .pharmacy-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.75);
        z-index: 10000;
        opacity: 0;
        visibility: hidden;
        transition: all var(--transition-normal);
        backdrop-filter: blur(4px);
        pointer-events: none;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .pharmacy-modal-overlay.active {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }
    
    .pharmacy-modal {
        position: relative;
        width: 90%;
        max-width: 900px;
        max-height: 85vh;
        background: var(--bg-secondary);
        border-radius: var(--radius-lg);
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        z-index: 10001;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        transform: scale(0.9);
        opacity: 0;
        transition: all var(--transition-normal);
    }
    
    .pharmacy-modal-overlay.active .pharmacy-modal {
        transform: scale(1);
        opacity: 1;
    }
    
    .pharmacy-modal-header {
        padding: var(--spacing-xl);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-shrink: 0;
        background: var(--bg-card);
    }
    
    .pharmacy-modal-header h2 {
        color: var(--text-primary);
        font-size: 1.5rem;
        margin: 0;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: var(--spacing-md);
    }
    
    .pharmacy-modal-close {
        background: transparent;
        border: none;
        color: var(--text-secondary);
        font-size: 1.5rem;
        cursor: pointer;
        padding: var(--spacing-sm);
        border-radius: var(--radius-md);
        transition: all var(--transition-normal);
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    
    .pharmacy-modal-close:hover {
        background: var(--bg-hover);
        color: var(--text-primary);
    }
    
    .pharmacy-modal-body {
        flex: 1;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        padding: var(--spacing-xl);
        min-height: 200px;
        max-height: calc(85vh - 90px); /* 85vh minus header height (approximately 90px including padding and border) */
        color: var(--text-primary);
        background: var(--bg-secondary);
        -webkit-overflow-scrolling: touch; /* Smooth scrolling on iOS */
        scroll-behavior: smooth; /* Smooth scrolling */
    }
    
    /* Ensure Expiry Monitoring content is fully scrollable */
    #pharmacyModalBody .module-content-section {
        margin-bottom: var(--spacing-xl);
    }
    
    #pharmacyModalBody .module-content-section:last-child {
        margin-bottom: 0;
        padding-bottom: var(--spacing-md); /* Extra padding at bottom for last section */
    }
    
    .pharmacy-modal-body::-webkit-scrollbar {
        width: 8px;
    }
    
    .pharmacy-modal-body::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.05);
        border-radius: 4px;
    }
    
    .pharmacy-modal-body::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.2);
        border-radius: 4px;
    }
    
    .pharmacy-modal-body::-webkit-scrollbar-thumb:hover {
        background: rgba(255, 255, 255, 0.3);
    }
    
    /* Firefox scrollbar */
    .pharmacy-modal-body {
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.2) rgba(255, 255, 255, 0.05);
    }
    
    .pharmacy-modal-footer {
        padding: var(--spacing-lg) var(--spacing-xl);
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        display: flex;
        justify-content: flex-end;
        gap: var(--spacing-md);
        flex-shrink: 0;
        background: var(--bg-card);
    }
    
    /* Ensure modal content is always visible */
    #pharmacyModalBody {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        min-height: 200px !important;
        /* Allow scrolling - removed overflow: visible !important */
    }
    
    /* Success message styling */
    .pharmacy-modal-success-msg {
        background: rgba(16, 185, 129, 0.1);
        border-left: 4px solid #10b981;
        color: #10b981;
        padding: var(--spacing-md);
        border-radius: var(--radius-md);
        margin-bottom: var(--spacing-lg);
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: var(--spacing-sm);
    }
    
    /* Nested modals (for medicine add/edit forms inside pharmacy modal) */
    .modal {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.85);
        z-index: 20000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: var(--spacing-xl);
    }
    
    /* Ensure nested modals appear above pharmacy modal */
    #pharmacyModalOverlay.active ~ * .modal,
    #pharmacyModalOverlay.active .modal {
        z-index: 20001;
    }
    
    .modal.active {
        display: flex;
    }
    
    .modal-content {
        background: var(--bg-secondary);
        border-radius: var(--radius-lg);
        width: 100%;
        max-width: 600px;
        max-height: 90vh;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
    }
    
    .modal-header {
        padding: var(--spacing-lg);
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: var(--bg-card);
    }
    
    .modal-header h3 {
        color: var(--text-primary);
        font-size: 1.25rem;
        margin: 0;
        font-weight: 600;
    }
    
    .modal-close {
        background: transparent;
        border: none;
        color: var(--text-secondary);
        font-size: 1.25rem;
        cursor: pointer;
        padding: var(--spacing-sm);
        border-radius: var(--radius-md);
        transition: all var(--transition-normal);
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .modal-close:hover {
        background: var(--bg-hover);
        color: var(--text-primary);
    }
    
    .modal-body {
        padding: var(--spacing-lg);
        overflow-y: auto;
        flex: 1;
        color: var(--text-primary);
        min-height: 100px;
    }
    
    .form-row {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-md);
    }
    
    .form-actions {
        display: flex !important;
        justify-content: flex-end;
        gap: var(--spacing-md);
        margin-top: var(--spacing-lg);
        padding-top: var(--spacing-lg);
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        visibility: visible !important;
        opacity: 1 !important;
        height: auto !important;
        overflow: visible !important;
    }
    
    .btn-cancel, .btn-save {
        padding: var(--spacing-md) var(--spacing-lg);
        border: none;
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        visibility: visible !important;
        opacity: 1 !important;
        z-index: 10;
        position: relative;
        min-width: 120px;
    }
    
    .btn-cancel {
        background: var(--bg-tertiary);
        color: var(--text-primary);
    }
    
    .btn-cancel:hover {
        background: var(--bg-hover);
    }
    
    .btn-cancel:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }
    
    .btn-save {
        background: var(--accent-primary);
        color: white;
    }
    
    .btn-save:hover:not(:disabled) {
        background: #2563eb;
    }
    
    .btn-save:disabled {
        opacity: 0.7;
        cursor: wait;
    }
    
    .error-message {
        color: var(--status-danger);
        font-size: 0.875rem;
        margin-top: var(--spacing-xs);
        display: none;
    }
    
    .error-message.show {
        display: block;
    }
    
    input.error, select.error {
        border-color: var(--status-danger) !important;
    }
    
    .view-detail {
        padding: var(--spacing-sm) 0;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        display: flex;
        gap: var(--spacing-md);
    }
    
    .view-detail strong {
        color: var(--text-primary);
        min-width: 120px;
    }
    
    .view-detail span {
        color: var(--text-secondary);
    }
    
    .empty-state {
        text-align: center;
        padding: var(--spacing-xl);
        color: var(--text-muted);
        font-style: italic;
    }
    
    .search-input {
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
        width: 100%;
    }
    
    .search-input:focus {
        outline: none;
        border-color: var(--accent-primary);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .btn-action {
        padding: var(--spacing-xs) var(--spacing-md);
        border: none;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: all var(--transition-normal);
        margin-right: var(--spacing-xs);
    }
    
    .btn-view {
        background: rgba(59, 130, 246, 0.2);
        color: #3b82f6;
    }
    
    .btn-view:hover {
        background: rgba(59, 130, 246, 0.3);
    }
    
    .btn-edit {
        background: rgba(245, 158, 11, 0.2);
        color: #f59e0b;
    }
    
    .btn-edit:hover {
        background: rgba(245, 158, 11, 0.3);
    }
    
    .btn-delete {
        background: rgba(239, 68, 68, 0.2);
        color: #ef4444;
    }
    
    .btn-delete:hover {
        background: rgba(239, 68, 68, 0.3);
    }
    
    /* Module Content Styles */
    .module-content-section {
        margin-bottom: var(--spacing-xl);
    }
    
    .module-content-section h3 {
        color: var(--text-primary);
        font-size: 1.25rem;
        margin: 0 0 var(--spacing-md) 0;
        font-weight: 600;
    }
    
    .module-table {
        width: 100%;
        border-collapse: collapse;
        background: var(--bg-card);
        border-radius: var(--radius-md);
        overflow: hidden;
    }
    
    .module-table thead {
        background: var(--bg-tertiary);
    }
    
    .module-table th {
        padding: var(--spacing-md);
        text-align: left;
        color: var(--text-primary);
        font-weight: 600;
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .module-table td {
        padding: var(--spacing-md);
        color: var(--text-secondary);
        border-bottom: 1px solid rgba(255, 255, 255, 0.03);
    }
    
    .module-table tbody tr:hover {
        background: var(--bg-hover);
    }
    
    .status-badge {
        padding: 0.25rem 0.75rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-block;
    }
    
    .status-badge.in-stock {
        background: rgba(16, 185, 129, 0.2);
        color: #10b981;
    }
    
    .status-badge.low-stock {
        background: rgba(245, 158, 11, 0.2);
        color: #f59e0b;
    }
    
    .status-badge.out-of-stock {
        background: rgba(239, 68, 68, 0.2);
        color: #ef4444;
    }
    
    .status-badge.expired {
        background: rgba(220, 38, 38, 0.2);
        color: #dc2626;
    }
    
    .module-form {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-md);
    }
    
    .form-group {
        display: flex;
        flex-direction: column;
        gap: var(--spacing-xs);
    }
    
    .form-group label {
        color: var(--text-primary);
        font-size: 0.875rem;
        font-weight: 500;
    }
    
    .form-group input,
    .form-group select,
    .form-group textarea {
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
        font-family: 'Inter', sans-serif;
    }
    
    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--accent-primary);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .btn {
        padding: var(--spacing-md) var(--spacing-lg);
        border: none;
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--spacing-xs);
    }
    
    .btn-primary {
        background: var(--accent-primary);
        color: white;
    }
    
    .btn-primary:hover {
        background: #2563eb;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
    }
    
    .btn-secondary {
        background: var(--bg-tertiary);
        color: var(--text-primary);
        border: 1px solid rgba(255, 255, 255, 0.1);
    }
    
    .btn-secondary:hover {
        background: var(--bg-hover);
    }
    
    .btn-danger {
        background: var(--status-danger);
        color: white;
    }
    
    .btn-danger:hover {
        background: #dc2626;
    }
    
    .btn-sm {
        padding: var(--spacing-xs) var(--spacing-md);
        font-size: 0.875rem;
    }
    
    .module-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-xl);
    }
    
    .module-stat-card {
        background: var(--bg-card);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        padding: var(--spacing-md);
        text-align: center;
    }
    
    .module-stat-value {
        color: var(--text-primary);
        font-size: 2rem;
        font-weight: 700;
        margin: 0;
    }
    
    .module-stat-label {
        color: var(--text-muted);
        font-size: 0.875rem;
        margin: var(--spacing-xs) 0 0 0;
    }
    
    @media (max-width: 1200px) {
        .pharmacy-modules-grid {
            grid-template-columns: repeat(2, 1fr);
            grid-template-rows: repeat(3, 1fr);
        }
        
        .pharmacy-slide-panel {
            width: 70%;
        }
    }
    
    @media (max-width: 768px) {
        .pharmacy-modules-grid {
            grid-template-columns: 1fr;
            grid-template-rows: repeat(6, auto);
        }
        
        .pharmacy-slide-panel {
            width: 90%;
        }
    }
    
    /* Notification Animations */
    @keyframes slideInRight {
        from {
            transform: translateX(400px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOutRight {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(400px);
            opacity: 0;
        }
    }
</style>

<div class="pharmacy-container" id="pharmacyPage">
    <div class="pharmacy-header">
        <h1><i class="fas fa-pills"></i> Pharmacy Management</h1>
        <p>Manage medications, inventory, and pharmacy operations</p>
    </div>
    
    <!-- Module Cards Grid - 3x2 -->
    <div class="pharmacy-modules-grid" id="pharmacyModulesGrid">
        <!-- Dispense Medication -->
        <button type="button" class="pharmacy-module-card pharmacy-card" data-module="dispense" data-action="dispense">
            <div class="pharmacy-module-icon">
                <i class="fas fa-prescription-bottle-alt"></i>
            </div>
            <h3 class="pharmacy-module-title">Dispense Medication</h3>
            <p class="pharmacy-module-desc">Issue medicines to patients</p>
        </button>
        
        <!-- Medicine Inventory -->
        <button type="button" class="pharmacy-module-card pharmacy-card" data-module="inventory" data-action="inventory">
            <div class="pharmacy-module-icon">
                <i class="fas fa-boxes"></i>
            </div>
            <h3 class="pharmacy-module-title">Medicine Inventory</h3>
            <p class="pharmacy-module-desc">View and manage stock levels</p>
        </button>
        
        <!-- Manage Medicine -->
        <button type="button" class="pharmacy-module-card pharmacy-card" data-module="manage" data-action="manage">
            <div class="pharmacy-module-icon">
                <i class="fas fa-capsules"></i>
            </div>
            <h3 class="pharmacy-module-title">Manage Medicine</h3>
            <p class="pharmacy-module-desc">Add, edit, or delete medicines</p>
        </button>
        
        <!-- Low Stock Alert -->
        <button type="button" class="pharmacy-module-card pharmacy-card" data-module="lowstock" data-action="lowstock">
            <?php if ($lowStockCount > 0): ?>
                <span class="pharmacy-module-badge"><?php echo $lowStockCount; ?></span>
            <?php endif; ?>
            <div class="pharmacy-module-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3 class="pharmacy-module-title">Low Stock Alert</h3>
            <p class="pharmacy-module-desc">Medicines running low</p>
        </button>
        
        <!-- Expiry Monitoring -->
        <button type="button" class="pharmacy-module-card pharmacy-card" data-module="expiry" data-action="expiry">
            <?php if ($expiringCount > 0 || $expiredCount > 0): ?>
                <span class="pharmacy-module-badge"><?php echo $expiringCount + $expiredCount; ?></span>
            <?php endif; ?>
            <div class="pharmacy-module-icon">
                <i class="fas fa-calendar-times"></i>
            </div>
            <h3 class="pharmacy-module-title">Expiry Monitoring</h3>
            <p class="pharmacy-module-desc">Track expiring medicines</p>
        </button>
        
        <!-- Pharmacy Report -->
        <button type="button" class="pharmacy-module-card pharmacy-card" data-module="report" data-action="report">
            <div class="pharmacy-module-icon">
                <i class="fas fa-chart-bar"></i>
            </div>
            <h3 class="pharmacy-module-title">Pharmacy Report</h3>
            <p class="pharmacy-module-desc">Generate analytics and reports</p>
        </button>
    </div>
</div>

<!-- Unified Pharmacy Modal -->
<div class="pharmacy-modal-overlay" id="pharmacyModalOverlay">
    <div class="pharmacy-modal" id="pharmacyModal">
        <div class="pharmacy-modal-header">
            <h2 id="pharmacyModalTitle"><i class="fas fa-pills"></i> Pharmacy Module</h2>
            <button type="button" class="pharmacy-modal-close" id="pharmacyModalClose" aria-label="Close modal">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="pharmacy-modal-body" id="pharmacyModalBody">
            <!-- Dynamic content will be injected here -->
        </div>
        <div class="pharmacy-modal-footer" id="pharmacyModalFooter" style="display: none;">
            <!-- Optional footer content -->
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';
    
    const PharmacyManager = {
        initialized: false,
        currentModule: null,
        
        init: function() {
            if (this.initialized) return;
            this.initialized = true;
            
            // Setup modal close handlers
            this.setupModalHandlers();
        },
        
        setupModalHandlers: function() {
            // Close button
            const closeBtn = document.getElementById('pharmacyModalClose');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => this.closeModal());
            }
            
            // Overlay click (close when clicking outside modal)
            const overlay = document.getElementById('pharmacyModalOverlay');
            if (overlay) {
                overlay.addEventListener('click', (e) => {
                    // Only close if clicking directly on overlay, not modal content
                    if (e.target === overlay) {
                        this.closeModal();
                    }
                });
            }
            
            // ESC key to close modal
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    const overlay = document.getElementById('pharmacyModalOverlay');
                    if (overlay && overlay.classList.contains('active')) {
                        this.closeModal();
                    }
                }
            });
        },
        
        openPharmacyModule: function(module) {
            console.log('Opening pharmacy module:', module);
            this.openPharmacyModal(module);
        },
        
        openPharmacyModal: function(type) {
            const overlay = document.getElementById('pharmacyModalOverlay');
            const modal = document.getElementById('pharmacyModal');
            const title = document.getElementById('pharmacyModalTitle');
            const body = document.getElementById('pharmacyModalBody');
            
            if (!overlay || !modal || !title || !body) {
                console.error('Pharmacy modal elements not found');
                return;
            }
            
            this.currentModule = type;
            
            // Set dynamic title based on module type
            const titles = {
                'dispense': '<i class="fas fa-prescription-bottle-alt"></i> Dispense Medication',
                'inventory': '<i class="fas fa-boxes"></i> Medicine Inventory',
                'manage': '<i class="fas fa-capsules"></i> Manage Medicine',
                'lowstock': '<i class="fas fa-exclamation-triangle"></i> Low Stock Alert',
                'expiry': '<i class="fas fa-calendar-times"></i> Expiry Monitoring',
                'report': '<i class="fas fa-chart-bar"></i> Pharmacy Report'
            };
            
            title.innerHTML = titles[type] || '<i class="fas fa-pills"></i> Pharmacy Module';
            
            // Display success message at top of modal body
            const successMsg = `
                <div class="pharmacy-modal-success-msg">
                    <i class="fas fa-check-circle"></i>
                    <span>This modal has been opened successfully. Please proceed with the selected pharmacy feature.</span>
                </div>
            `;
            
            // Show loading state
            body.innerHTML = successMsg + '<div style="text-align: center; padding: 2rem; color: var(--text-muted);"><i class="fas fa-spinner fa-spin" style="font-size: 2rem; margin-bottom: 1rem;"></i><p>Loading module content...</p></div>';
            
            // Open modal
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden'; // Prevent body scroll
            
            // Reset scroll position to top when opening modal
            body.scrollTop = 0;
            
            // Load module content using PharmacyClient
            this.loadModuleContent(type, body);
        },
        
        loadModuleContent: function(module, bodyEl) {
            // Check if PharmacyClient is available
            if (window.PharmacyClient) {
                // Use PharmacyClient to mount the module
                const root = document.createElement('div');
                root.id = 'pharmacyModuleRoot';
                
                // Clear previous content but keep success message
                const successMsg = bodyEl.querySelector('.pharmacy-modal-success-msg');
                bodyEl.innerHTML = '';
                if (successMsg) {
                    bodyEl.appendChild(successMsg);
                }
                bodyEl.appendChild(root);
                
                // Mount the appropriate module
                const mountMethods = {
                    'dispense': 'mountDispense',
                    'inventory': 'mountInventory',
                    'manage': 'mountManage',
                    'lowstock': 'mountLowStock',
                    'expiry': 'mountExpiry',
                    'report': 'mountReport'
                };
                
                const mountMethod = mountMethods[module];
                if (mountMethod && typeof window.PharmacyClient[mountMethod] === 'function') {
                    window.PharmacyClient[mountMethod](root)
                        .then(() => {
                            console.log(`Module ${module} loaded successfully`);
                        })
                        .catch(error => {
                            console.error(`Error loading module ${module}:`, error);
                            this.showError(bodyEl, error);
                        });
                } else {
                    // Fallback: try to load PHP file
                    this.loadModuleFromPHP(module, bodyEl);
                }
            } else {
                // Fallback: load PHP file directly
                this.loadModuleFromPHP(module, bodyEl);
            }
        },
        
        loadModuleFromPHP: function(module, bodyEl) {
            const currentPath = window.location.pathname;
            let basePath = 'modules/pharmacy_modules/';
            
            if (currentPath.includes('/admin/')) {
                basePath = 'modules/pharmacy_modules/';
            } else {
                basePath = 'admin/modules/pharmacy_modules/';
            }
            
            const moduleFile = module + '.php';
            
            fetch(`${basePath}${moduleFile}`)
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    return response.text();
                })
                .then(html => {
                    const tempDiv = document.createElement('div');
                    tempDiv.innerHTML = html;
                    
                    const moduleContainer = tempDiv.querySelector('.module-container');
                    const content = moduleContainer ? moduleContainer.innerHTML : html;
                    
                    // Keep success message and add content
                    const successMsg = bodyEl.querySelector('.pharmacy-modal-success-msg');
                    bodyEl.innerHTML = '';
                    if (successMsg) {
                        bodyEl.appendChild(successMsg);
                    }
                    
                    const contentDiv = document.createElement('div');
                    contentDiv.innerHTML = content;
                    bodyEl.appendChild(contentDiv);
                    
                    // Re-inject scripts
                    const scripts = tempDiv.querySelectorAll('script');
                    scripts.forEach(script => {
                        const newScript = document.createElement('script');
                        if (script.src) {
                            newScript.src = script.src;
                        } else {
                            newScript.textContent = script.textContent;
                        }
                        bodyEl.appendChild(newScript);
                    });
                    
                    // Initialize module scripts
                    this.initModuleScripts(module);
                })
                .catch(error => {
                    console.error('Error loading module:', error);
                    this.showError(bodyEl, error);
                });
        },
        
        showError: function(bodyEl, error) {
            const successMsg = bodyEl.querySelector('.pharmacy-modal-success-msg');
            bodyEl.innerHTML = '';
            if (successMsg) {
                bodyEl.appendChild(successMsg);
            }
            
            const errorDiv = document.createElement('div');
            errorDiv.style.cssText = 'text-align: center; padding: 2rem;';
            errorDiv.innerHTML = `
                <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: var(--status-danger); margin-bottom: 1rem;"></i>
                <h3 style="color: var(--text-primary); margin-bottom: 0.5rem;">Error Loading Module</h3>
                <p style="color: var(--text-muted);">${this.escapeHtml(error.message || 'Unknown error')}</p>
            `;
            bodyEl.appendChild(errorDiv);
        },
        
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },
        
        initModuleScripts: function(module) {
            // Trigger custom event for module initialization
            const event = new CustomEvent('pharmacyModuleLoaded', { 
                detail: { module: module } 
            });
            document.dispatchEvent(event);
        },
        
        showNotification: function(message, type = 'success') {
            if (window.MedHospitalApp && window.MedHospitalApp.showToast) {
                window.MedHospitalApp.showToast(message, type);
            } else {
                const notification = document.createElement('div');
                notification.style.cssText = `
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: ${type === 'success' ? '#10b981' : '#ef4444'};
                    color: white;
                    padding: 1rem 1.5rem;
                    border-radius: 8px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
                    z-index: 20001;
                    animation: slideInRight 0.3s ease;
                `;
                notification.textContent = message;
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    notification.style.animation = 'slideOutRight 0.3s ease';
                    setTimeout(() => notification.remove(), 300);
                }, 3000);
            }
        },
        
        closeModal: function() {
            console.log('Closing pharmacy modal');
            const overlay = document.getElementById('pharmacyModalOverlay');
            const body = document.getElementById('pharmacyModalBody');
            
            if (overlay) {
                overlay.classList.remove('active');
            }
            
            if (body) {
                // Clear content when closing
                body.innerHTML = '';
            }
            
            // Restore body scroll
            document.body.style.overflow = '';
            
            this.currentModule = null;
        }
    };
    
    // Initialize when DOM is ready
    function initPharmacyManager() {
        const container = document.getElementById('pharmacyPage');
        if (container && !PharmacyManager.initialized) {
            PharmacyManager.init();
        }
    }
    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPharmacyManager);
    } else {
        initPharmacyManager();
    }
    
    // Re-initialize if pharmacy page is loaded dynamically
    document.addEventListener('moduleLoaded', (e) => {
        if (e.detail && e.detail.module === 'pharmacy') {
            setTimeout(initPharmacyManager, 100);
        }
    });
    
    // Expose globally
    window.PharmacyManager = PharmacyManager;
    window.openPharmacyModule = function(module) {
        if (PharmacyManager) {
            PharmacyManager.openPharmacyModule(module);
        }
    };
    
    // Expose openPharmacyModal for direct calls
    window.openPharmacyModal = function(type) {
        if (PharmacyManager) {
            PharmacyManager.openPharmacyModal(type);
        }
    };
})();
</script>

<!-- Load Pharmacy Client for module functionality -->
<script src="modules/pharmacy_modules/pharmacy-client.js"></script>

<?php $conn->close(); ?>
