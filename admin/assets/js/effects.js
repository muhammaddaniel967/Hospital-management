/**
 * MedHospital System - Effects & Animation Helper
 * Adds smooth animations and visual feedback to interactions
 */

(function() {
    'use strict';
    
    const Effects = {
        init: function() {
            this.addRippleEffect();
            this.addLoadingStates();
            this.addSuccessAnimations();
            this.addTableAnimations();
        },
        
        /**
         * Add ripple effect to buttons on click
         */
        addRippleEffect: function() {
            document.addEventListener('click', function(e) {
                const button = e.target.closest('button, .btn');
                if (!button || button.disabled) return;
                
                // Skip if already has ripple
                if (button.querySelector('.ripple-effect')) return;
                
                const ripple = document.createElement('span');
                ripple.classList.add('ripple-effect');
                
                const rect = button.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                
                ripple.style.width = ripple.style.height = size + 'px';
                ripple.style.left = x + 'px';
                ripple.style.top = y + 'px';
                
                button.style.position = 'relative';
                button.style.overflow = 'hidden';
                button.appendChild(ripple);
                
                setTimeout(() => {
                    ripple.remove();
                }, 600);
            });
        },
        
        /**
         * Add loading states to forms
         */
        addLoadingStates: function() {
            document.addEventListener('submit', function(e) {
                const form = e.target;
                if (!form.hasAttribute('data-form-type')) return;
                
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    const originalText = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                    submitBtn.classList.add('loading-pulse');
                    
                    // Re-enable after 5 seconds as fallback
                    setTimeout(() => {
                        if (submitBtn.disabled) {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalText;
                            submitBtn.classList.remove('loading-pulse');
                        }
                    }, 5000);
                }
            });
        },
        
        /**
         * Add success animations
         */
        addSuccessAnimations: function() {
            // Listen for success notifications
            const observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    mutation.addedNodes.forEach(function(node) {
                        if (node.nodeType === 1) {
                            if (node.classList && node.classList.contains('notification')) {
                                node.style.animation = 'slideInRight 0.4s cubic-bezier(0.4, 0, 0.2, 1)';
                            }
                        }
                    });
                });
            });
            
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        },
        
        /**
         * Add table row animations
         */
        addTableAnimations: function() {
            // Animate table rows on load
            const tables = document.querySelectorAll('.medicine-table, .dispense-table');
            tables.forEach(function(table) {
                const rows = table.querySelectorAll('tbody tr');
                rows.forEach(function(row, index) {
                    row.style.opacity = '0';
                    row.style.transform = 'translateX(-20px)';
                    
                    setTimeout(function() {
                        row.style.transition = 'all 0.3s ease';
                        row.style.opacity = '1';
                        row.style.transform = 'translateX(0)';
                    }, index * 50);
                });
            });
        },
        
        /**
         * Show toast notification with animation
         */
        showToast: function(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = `toast toast-${type}`;
            toast.textContent = message;
            
            toast.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? '#10b981' : type === 'error' ? '#ef4444' : '#3b82f6'};
                color: white;
                padding: 1rem 1.5rem;
                border-radius: 8px;
                box-shadow: 0 8px 24px rgba(0,0,0,0.3);
                z-index: 30000;
                animation: slideInRight 0.4s cubic-bezier(0.4, 0, 0.2, 1);
                max-width: 400px;
            `;
            
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s ease-in';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        },
        
        /**
         * Add shake animation to invalid inputs
         */
        shakeElement: function(element) {
            element.classList.add('shake');
            setTimeout(() => {
                element.classList.remove('shake');
            }, 500);
        },
        
        /**
         * Add pulse animation
         */
        pulseElement: function(element) {
            element.classList.add('pulse');
            setTimeout(() => {
                element.classList.remove('pulse');
            }, 1000);
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => Effects.init());
    } else {
        Effects.init();
    }
    
    // Expose globally
    window.Effects = Effects;
})();

/* Add ripple effect CSS */
const style = document.createElement('style');
style.textContent = `
    .ripple-effect {
        position: absolute;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.5);
        transform: scale(0);
        animation: ripple 0.6s ease-out;
        pointer-events: none;
    }
    
    @keyframes ripple {
        to {
            transform: scale(4);
            opacity: 0;
        }
    }
    
    .shake {
        animation: shake 0.5s;
    }
    
    @keyframes shake {
        0%, 100% { transform: translateX(0); }
        25% { transform: translateX(-10px); }
        75% { transform: translateX(10px); }
    }
`;
document.head.appendChild(style);
