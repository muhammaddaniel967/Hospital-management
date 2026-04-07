<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
?>
<style>
    .chatbox-management {
        color: var(--text-primary);
        height: 100%;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    
    .chatbox-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: var(--spacing-lg);
        flex-shrink: 0;
    }
    
    .chatbox-header h2 {
        color: var(--text-primary);
        font-size: 1.5rem;
        margin: 0;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: var(--spacing-md);
    }
    
    .chatbox-tabs {
        display: flex;
        gap: var(--spacing-md);
        margin-bottom: var(--spacing-lg);
        border-bottom: 2px solid rgba(255, 255, 255, 0.1);
        flex-shrink: 0;
    }
    
    .chatbox-tab {
        padding: var(--spacing-md) var(--spacing-lg);
        background: transparent;
        border: none;
        border-bottom: 3px solid transparent;
        color: var(--text-secondary);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
    }
    
    .chatbox-tab:hover {
        color: var(--text-primary);
    }
    
    .chatbox-tab.active {
        color: var(--accent-primary);
        border-bottom-color: var(--accent-primary);
    }
    
    .tab-content {
        display: none;
        flex: 1;
        overflow-y: auto;
    }
    
    .tab-content.active {
        display: block;
    }
    
    .settings-form {
        max-width: 800px;
    }
    
    .form-group {
        margin-bottom: var(--spacing-lg);
    }
    
    .form-group label {
        display: block;
        color: var(--text-primary);
        font-size: 0.875rem;
        font-weight: 500;
        margin-bottom: var(--spacing-xs);
    }
    
    .form-group input,
    .form-group textarea {
        width: 100%;
        padding: var(--spacing-md);
        background: var(--bg-tertiary);
        border: 1px solid rgba(255, 255, 255, 0.05);
        border-radius: var(--radius-md);
        color: var(--text-primary);
        font-size: 0.95rem;
        font-family: 'Inter', sans-serif;
        box-sizing: border-box;
    }
    
    .form-group textarea {
        min-height: 100px;
        resize: vertical;
    }
    
    .form-group input:focus,
    .form-group textarea:focus {
        outline: none;
        border-color: var(--accent-primary);
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .form-hint {
        color: var(--text-muted);
        font-size: 0.8rem;
        margin-top: 0.25rem;
    }
    
    .error-message {
        color: var(--status-danger);
        font-size: 0.875rem;
        margin-top: 0.25rem;
        display: none;
    }
    
    .error-message.show {
        display: block;
    }
    
    .faq-table {
        width: 100%;
        background: var(--bg-card);
        border-radius: var(--radius-lg);
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, 0.05);
    }
    
    .faq-table table {
        width: 100%;
        border-collapse: collapse;
    }
    
    .faq-table th {
        padding: var(--spacing-md);
        text-align: left;
        color: var(--text-primary);
        font-weight: 600;
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        background: var(--bg-tertiary);
    }
    
    .faq-table td {
        padding: var(--spacing-md);
        color: var(--text-secondary);
        border-bottom: 1px solid rgba(255, 255, 255, 0.03);
        font-size: 0.9rem;
    }
    
    .faq-table tbody tr:hover {
        background: var(--bg-hover);
    }
    
    .faq-table tbody tr {
        position: relative;
        z-index: 1;
    }
    
    .faq-table tbody td {
        position: relative;
        z-index: 1;
    }
    
    .faq-table tbody td:last-child {
        z-index: 100 !important;
        position: relative !important;
    }
    
    /* CRITICAL: Ensure action buttons are always on top */
    .faq-table tbody td:last-child button {
        z-index: 101 !important;
        position: relative !important;
        pointer-events: auto !important;
    }
    
    /* Ensure no overlays block buttons */
    .faq-table::before,
    .faq-table::after {
        display: none !important;
        pointer-events: none !important;
    }
    
    /* Remove pointer-events blocking from pseudo-elements on rows */
    .faq-table tbody tr::before,
    .faq-table tbody tr::after {
        display: none !important;
        pointer-events: none !important;
    }
    
    /* Ensure table container doesn't block clicks */
    .faq-table {
        position: relative;
        z-index: 1;
        pointer-events: auto !important;
    }
    
    .faq-table table {
        position: relative;
        z-index: 1;
    }
    
    .faq-table tbody {
        position: relative;
        z-index: 1;
        pointer-events: auto !important;
    }
    
    .status-badge {
        padding: 0.25rem 0.75rem;
        border-radius: var(--radius-sm);
        font-size: 0.75rem;
        font-weight: 600;
        display: inline-block;
    }
    
    .status-badge.active {
        background: rgba(16, 185, 129, 0.2);
        color: #10b981;
    }
    
    .status-badge.inactive {
        background: rgba(239, 68, 68, 0.2);
        color: #ef4444;
    }
    
    .btn-action {
        padding: var(--spacing-xs) var(--spacing-md);
        border: none;
        border-radius: var(--radius-sm);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer !important;
        transition: all var(--transition-normal);
        margin-right: var(--spacing-xs);
        pointer-events: auto !important;
        z-index: 100 !important;
        position: relative !important;
        display: inline-block !important;
        opacity: 1 !important;
        visibility: visible !important;
        user-select: none;
        -webkit-user-select: none;
    }
    
    /* CRITICAL: Ensure buttons are always clickable */
    .btn-action.btn-edit,
    .btn-action.btn-delete {
        pointer-events: auto !important;
        cursor: pointer !important;
        z-index: 100 !important;
        position: relative !important;
    }
    
    .btn-action:hover {
        opacity: 0.9;
        transform: translateY(-1px);
    }
    
    .btn-action:active {
        transform: translateY(0);
    }
    
    .btn-edit {
        background: #f59e0b;
        color: white;
    }
    
    .btn-edit:hover {
        background: #d97706;
    }
    
    .btn-delete {
        background: var(--status-danger);
        color: white;
    }
    
    .btn-delete:hover {
        background: #dc2626;
    }
    
    .btn-save {
        padding: var(--spacing-md) var(--spacing-lg);
        background: var(--accent-primary);
        color: white;
        border: none;
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
    }
    
    .btn-save:hover {
        background: #2563eb;
    }
    
    .btn-cancel {
        padding: var(--spacing-md) var(--spacing-lg);
        background: var(--bg-tertiary);
        color: var(--text-primary);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: var(--radius-md);
        font-size: 0.95rem;
        font-weight: 600;
        cursor: pointer;
        transition: all var(--transition-normal);
    }
    
    .btn-cancel:hover {
        background: var(--bg-hover);
    }
    
    .form-actions {
        display: flex;
        gap: var(--spacing-md);
        justify-content: flex-end;
        margin-top: var(--spacing-lg);
    }
    
    .empty-state {
        text-align: center;
        padding: 3rem;
        color: var(--text-muted);
    }
    
    /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.7);
        z-index: 100000;
        align-items: center;
        justify-content: center;
        backdrop-filter: blur(4px);
    }
    
    .modal.active {
        display: flex;
    }
    
    .modal-content {
        background: var(--bg-secondary);
        border-radius: var(--radius-lg);
        padding: var(--spacing-xl);
        width: 90%;
        max-width: 600px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        position: relative;
    }
    
    .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: var(--spacing-lg);
    }
    
    .modal-header h3 {
        color: var(--text-primary);
        font-size: 1.5rem;
        margin: 0;
        font-weight: 700;
    }
    
    .modal-close {
        background: transparent;
        border: none;
        color: var(--text-secondary);
        font-size: 1.5rem;
        cursor: pointer;
        padding: var(--spacing-sm);
        border-radius: var(--radius-md);
        transition: all var(--transition-normal);
    }
    
    .modal-close:hover {
        background: var(--bg-hover);
        color: var(--text-primary);
    }
</style>

<div class="chatbox-management" id="chatboxManagement">
    <div class="chatbox-header">
        <h2>
            <i class="fas fa-comments"></i> Chatbox Settings
        </h2>
    </div>
    
    <div class="chatbox-tabs">
        <button class="chatbox-tab active" data-tab="settings">Settings</button>
        <button class="chatbox-tab" data-tab="faqs">FAQs</button>
    </div>
    
    <!-- Settings Tab -->
    <div class="tab-content active" id="settingsTab">
        <div class="settings-form">
            <form id="settingsForm">
                <input type="hidden" id="settingsId" name="id" value="0">
                
                <div class="form-group">
                    <label for="chatTitle">Chatbot Title <span style="color: var(--status-danger);">*</span></label>
                    <input type="text" id="chatTitle" name="title" required>
                    <div class="error-message" id="error_title"></div>
                </div>
                
                <div class="form-group">
                    <label for="welcomeMessage">Welcome Message <span style="color: var(--status-danger);">*</span></label>
                    <textarea id="welcomeMessage" name="welcome_message" required></textarea>
                    <div class="error-message" id="error_welcome_message"></div>
                </div>
                
                <div class="form-group">
                    <label for="fallbackMessage">Fallback Message <span style="color: var(--status-danger);">*</span></label>
                    <textarea id="fallbackMessage" name="fallback_message" required></textarea>
                    <div class="error-message" id="error_fallback_message"></div>
                </div>
                
                <div class="form-group">
                    <label for="businessHoursMessage">Business Hours Message (Optional)</label>
                    <textarea id="businessHoursMessage" name="business_hours_message"></textarea>
                    <div class="form-hint">This message will be shown during business hours if configured.</div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn-cancel" id="settingsCancel">Cancel</button>
                    <button type="submit" class="btn-save">Save Settings</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- FAQs Tab -->
    <div class="tab-content" id="faqsTab">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-lg);">
            <h3 style="color: var(--text-primary); margin: 0;">FAQ Management</h3>
            <button type="button" class="btn-save" id="btnAddFAQ">
                <i class="fas fa-plus"></i> Add FAQ
            </button>
        </div>
        
        <div class="faq-table">
            <table>
                <thead>
                    <tr>
                        <th>Keyword</th>
                        <th>Answer</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="faqsTableBody">
                    <tr>
                        <td colspan="4" class="empty-state">Loading FAQs...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- FAQ Modal -->
<div class="modal" id="faqModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="faqModalTitle">Add FAQ</h3>
            <button type="button" class="modal-close" id="faqModalClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <form id="faqForm">
                <input type="hidden" id="faqId" name="id" value="0">
                
                <div class="form-group">
                    <label for="faqKeyword">Keyword <span style="color: var(--status-danger);">*</span></label>
                    <input type="text" id="faqKeyword" name="keyword" placeholder="e.g., appointment" required>
                    <div class="form-hint">Users can type this keyword to trigger the answer (case-insensitive)</div>
                    <div class="error-message" id="error_keyword"></div>
                </div>
                
                <div class="form-group">
                    <label for="faqAnswer">Answer <span style="color: var(--status-danger);">*</span></label>
                    <textarea id="faqAnswer" name="answer" rows="5" required></textarea>
                    <div class="error-message" id="error_answer"></div>
                </div>
                
                <div class="form-group">
                    <label for="faqStatus">Status</label>
                    <select id="faqStatus" name="is_active" style="width: 100%; padding: var(--spacing-md); background: var(--bg-tertiary); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: var(--radius-md); color: var(--text-primary);">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn-cancel" id="faqCancel">Cancel</button>
                    <button type="submit" class="btn-save">Save FAQ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="modules/chatbox.js"></script>
