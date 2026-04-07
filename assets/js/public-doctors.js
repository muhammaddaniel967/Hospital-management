/**
 * Public Doctors Display
 * Loads and displays doctors from shared storage with real-time updates
 */

(function() {
    'use strict';
    
    const PublicDoctors = {
        doctors: [],
        gridElement: null,
        
        init: function() {
            this.gridElement = document.getElementById('doctorsGrid');
            if (!this.gridElement) {
                console.warn('Doctors grid not found');
                return;
            }
            
            // Load initial doctors
            this.loadDoctors();
            
            // Register for real-time updates
            if (window.DoctorsSync) {
                window.DoctorsSync.onUpdate((event) => {
                    console.log('Doctors updated, refreshing display...');
                    // Re-fetch from the shared DB source (do not trust localStorage payloads here)
                    this.loadDoctors();
                });
            } else {
                console.warn('DoctorsSync not available, using polling fallback');
                // Fallback: poll periodically
                setInterval(() => {
                    this.loadDoctors();
                }, 15000);
            }

            // Also poll DB periodically so newly-added Admin doctors appear without a refresh
            setInterval(() => this.loadDoctors(), 15000);
        },
        
        loadDoctors: function() {
            // Fetch EXPERT doctors only from the expert doctors API
            fetch('api/expert_doctors.php')
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    return response.json();
                })
                .then(payload => {
                    if (payload && payload.success) {
                        this.doctors = Array.isArray(payload.data) ? payload.data : [];
                    } else {
                        console.warn('Expert Doctors API returned error payload:', payload);
                        this.doctors = [];
                    }
                    this.renderDoctors();
                })
                .catch(error => {
                    console.warn('Could not load expert doctors from DB API, falling back to localStorage:', error);
                    // Fallback to localStorage (keeps page functional if API is temporarily unavailable)
                    if (window.DoctorsSync) {
                        const allDoctors = window.DoctorsSync.loadDoctors();
                        // Filter for active AND expert doctors
                        this.doctors = allDoctors.filter(doc => 
                            (doc.status || 'Active') === 'Active' && 
                            (doc.is_expert == 1 || doc.is_expert === true || doc.is_expert === '1')
                        );
                    } else {
                        try {
                            const stored = localStorage.getItem('medhospital_doctors_data');
                            const allDoctors = stored ? JSON.parse(stored) : [];
                            // Filter for active AND expert doctors
                            this.doctors = allDoctors.filter(doc => 
                                (doc.status || 'Active') === 'Active' && 
                                (doc.is_expert == 1 || doc.is_expert === true || doc.is_expert === '1')
                            );
                        } catch (e) {
                            console.error('Error loading from localStorage:', e);
                            this.doctors = [];
                        }
                    }
                    this.renderDoctors();
                });
        },
        
        renderDoctors: function() {
            if (!this.gridElement) return;
            
            // Filter only active AND expert doctors for public display (API should already do this)
            // Double-check filtering in case API doesn't filter properly
            const expertDoctors = this.doctors.filter(doc => 
                (doc.status || 'Active') === 'Active' && 
                (doc.is_expert == 1 || doc.is_expert === true || doc.is_expert === '1')
            );
            
            if (expertDoctors.length === 0) {
                this.gridElement.innerHTML = `
                    <div class="card slide-in" style="text-align: center; padding: 2rem; grid-column: 1 / -1;">
                        <p style="color: var(--text-muted);">No expert doctors available at the moment.</p>
                    </div>
                `;
                return;
            }
            
            // Add fade transition
            this.gridElement.style.opacity = '0';
            this.gridElement.style.transition = 'opacity 0.3s';
            
            setTimeout(() => {
                this.gridElement.innerHTML = expertDoctors.map((doc, index) => {
                    const specialty = doc.specialty || doc.specialization || 'General Medicine';
                    const designation = doc.designation || 'Doctor';
                    const qualification = doc.qualification || '';
                    
                    return `
                        <div class="card slide-in" style="animation-delay: ${index * 0.1}s;">
                            <h3>${this.escapeHtml(doc.doctor_name || doc.name || 'Dr. Unknown')}</h3>
                            <p style="color: var(--primary-purple); font-weight: 600; margin-bottom: 0.5rem;">
                                ${this.escapeHtml(designation)} | ${this.escapeHtml(specialty)}
                            </p>
                            ${qualification ? `<p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 0.5rem;">${this.escapeHtml(qualification)}</p>` : ''}
                            ${doc.phone ? `<p style="font-size: 0.85rem; color: var(--text-muted);"><i class="fas fa-phone"></i> ${this.escapeHtml(doc.phone)}</p>` : ''}
                            ${doc.email ? `<p style="font-size: 0.85rem; color: var(--text-muted);"><i class="fas fa-envelope"></i> ${this.escapeHtml(doc.email)}</p>` : ''}
                        </div>
                    `;
                }).join('');
                
                this.gridElement.style.opacity = '1';
            }, 100);
        },
        
        escapeHtml: function(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };
    
    // Initialize when DOM is ready
    function initPublicDoctors() {
        const doctorsSection = document.getElementById('doctors');
        if (!doctorsSection) {
            // Retry if section not loaded yet
            setTimeout(initPublicDoctors, 100);
            return;
        }
        
        PublicDoctors.init();
    }
    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPublicDoctors);
    } else {
        setTimeout(initPublicDoctors, 50);
    }
    
    window.PublicDoctors = PublicDoctors;
})();
