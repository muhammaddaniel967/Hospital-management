/**
 * Shared Doctors Data Manager
 * Handles real-time synchronization between Admin and Public pages
 * Uses localStorage + BroadcastChannel + storage events
 */

(function() {
    'use strict';
    
    const DoctorsSync = {
        storageKey: 'medhospital_doctors_data',
        syncKey: 'medhospital_doctors_sync',
        channel: null,
        listeners: [],
        
        init: function() {
            // Initialize BroadcastChannel for same-origin communication
            if (typeof BroadcastChannel !== 'undefined') {
                this.channel = new BroadcastChannel('medhospital_doctors');
                this.channel.onmessage = (event) => {
                    if (event.data.type === 'doctors_updated') {
                        this.notifyListeners();
                    }
                };
            }
            
            // Listen to localStorage changes (cross-tab)
            window.addEventListener('storage', (e) => {
                if (e.key === this.storageKey || e.key === this.syncKey) {
                    this.notifyListeners();
                }
            });
            
            console.log('DoctorsSync initialized');
        },
        
        /**
         * Load doctors from shared storage
         */
        loadDoctors: function() {
            try {
                const stored = localStorage.getItem(this.storageKey);
                if (stored) {
                    return JSON.parse(stored);
                }
            } catch (error) {
                console.error('Error loading doctors from storage:', error);
            }
            return [];
        },
        
        /**
         * Save doctors to shared storage
         */
        saveDoctors: function(doctors) {
            try {
                localStorage.setItem(this.storageKey, JSON.stringify(doctors));
                
                // Trigger sync event
                this.triggerSync();
                
                return true;
            } catch (error) {
                console.error('Error saving doctors to storage:', error);
                return false;
            }
        },
        
        /**
         * Trigger synchronization event
         */
        triggerSync: function() {
            // Update sync timestamp
            localStorage.setItem(this.syncKey, Date.now().toString());
            
            // Broadcast via BroadcastChannel
            if (this.channel) {
                this.channel.postMessage({
                    type: 'doctors_updated',
                    timestamp: Date.now()
                });
            }
            
            // Trigger custom event
            window.dispatchEvent(new CustomEvent('doctorsUpdated', {
                detail: { timestamp: Date.now() }
            }));
        },
        
        /**
         * Register a listener for doctors updates
         */
        onUpdate: function(callback) {
            this.listeners.push(callback);
            
            // Also listen to custom event
            window.addEventListener('doctorsUpdated', callback);
        },
        
        /**
         * Remove a listener
         */
        offUpdate: function(callback) {
            const index = this.listeners.indexOf(callback);
            if (index > -1) {
                this.listeners.splice(index, 1);
            }
            window.removeEventListener('doctorsUpdated', callback);
        },
        
        /**
         * Notify all listeners
         */
        notifyListeners: function() {
            const doctors = this.loadDoctors();
            this.listeners.forEach(callback => {
                try {
                    callback({ doctors });
                } catch (error) {
                    console.error('Error in doctors update listener:', error);
                }
            });
        },
        
        /**
         * Start polling as fallback (if needed)
         */
        startPolling: function(interval = 2000) {
            let lastSync = localStorage.getItem(this.syncKey);
            
            setInterval(() => {
                const currentSync = localStorage.getItem(this.syncKey);
                if (currentSync !== lastSync) {
                    lastSync = currentSync;
                    this.notifyListeners();
                }
            }, interval);
        }
    };
    
    // Auto-initialize
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => DoctorsSync.init());
    } else {
        DoctorsSync.init();
    }
    
    // Expose globally
    window.DoctorsSync = DoctorsSync;
})();
