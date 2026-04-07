/**
 * Public Chatbot Widget
 * Loads settings and FAQs from API and provides interactive chat interface
 */

(function() {
    'use strict';
    
    const Chatbot = {
        settings: null,
        faqs: [],
        isOpen: false,
        messages: [],
        
        init: function() {
            console.log('Initializing Chatbot...');
            this.createWidget();
            this.loadSettings();
            this.loadFAQs();
        },
        
        createWidget: function() {
            // Create widget container
            const widget = document.createElement('div');
            widget.className = 'chatbot-widget';
            widget.id = 'chatbotWidget';
            
            // Create chat button
            const button = document.createElement('button');
            button.className = 'chatbot-button';
            button.id = 'chatbotButton';
            button.innerHTML = '<i class="fas fa-comments"></i>';
            button.setAttribute('aria-label', 'Open chat');
            
            // Create chat window
            const window = document.createElement('div');
            window.className = 'chatbot-window';
            window.id = 'chatbotWindow';
            
            window.innerHTML = `
                <div class="chatbot-header">
                    <h3 id="chatbotTitle">
                        <img src="https://image.similarpng.com/file/similarpng/very-thumbnail/2021/06/Medical-Logo-Design-Symbol-Icon-on-transparent-background-PNG.png" alt="Logo" class="chatbot-logo">
                        <span class="chatbot-title-text">MedHospital Chat</span>
                    </h3>
                    <div class="chatbot-header-actions">
                        <button type="button" id="chatbotMinimize" aria-label="Minimize">
                            <i class="fas fa-minus"></i>
                        </button>
                        <button type="button" id="chatbotClose" aria-label="Close">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <div class="chatbot-body" id="chatbotBody">
                    <!-- Messages will be added here -->
                </div>
                <div class="chatbot-input-area">
                    <input type="text" class="chatbot-input" id="chatbotInput" placeholder="Type your message..." autocomplete="off">
                    <button type="button" class="chatbot-send-btn" id="chatbotSend">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>
            `;
            
            widget.appendChild(button);
            widget.appendChild(window);
            document.body.appendChild(widget);
            
            // Event listeners
            button.addEventListener('click', () => this.toggleChat());
            document.getElementById('chatbotClose').addEventListener('click', () => this.closeChat());
            document.getElementById('chatbotMinimize').addEventListener('click', () => this.closeChat());
            document.getElementById('chatbotSend').addEventListener('click', () => this.sendMessage());
            document.getElementById('chatbotInput').addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    this.sendMessage();
                }
            });
        },
        
        loadSettings: function() {
            fetch('api/chat_settings.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.data) {
                        this.settings = data.data;
                        this.updateUI();
                    } else {
                        console.warn('Failed to load chat settings, using defaults');
                        this.settings = {
                            title: 'MedHospital Chat',
                            welcome_message: 'Hi! How can I help you today?',
                            fallback_message: 'Sorry, I\'m not sure. Please contact us.'
                        };
                        this.updateUI();
                    }
                })
                .catch(error => {
                    console.error('Error loading chat settings:', error);
                    this.settings = {
                        title: 'MedHospital Chat',
                        welcome_message: 'Hi! How can I help you today?',
                        fallback_message: 'Sorry, I\'m not sure. Please contact us.'
                    };
                    this.updateUI();
                });
        },
        
        loadFAQs: function() {
            fetch('api/chat_faq.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success && Array.isArray(data.data)) {
                        this.faqs = data.data;
                    } else {
                        console.warn('Failed to load FAQs');
                        this.faqs = [];
                    }
                })
                .catch(error => {
                    console.error('Error loading FAQs:', error);
                    this.faqs = [];
                });
        },
        
        updateUI: function() {
            if (!this.settings) return;
            
            const title = document.getElementById('chatbotTitle');
            if (title) {
                const span = title.querySelector('.chatbot-title-text');
                if (span) {
                    span.textContent = this.settings.title || 'MedHospital Chat';
                } else {
                    title.textContent = this.settings.title || 'MedHospital Chat';
                }
            }
        },
        
        toggleChat: function() {
            if (this.isOpen) {
                this.closeChat();
            } else {
                this.openChat();
            }
        },
        
        openChat: function() {
            this.isOpen = true;
            const window = document.getElementById('chatbotWindow');
            const button = document.getElementById('chatbotButton');
            
            if (window) {
                window.classList.add('active');
            }
            if (button) {
                button.classList.add('active');
            }
            
            // Show welcome message if no messages yet
            if (this.messages.length === 0 && this.settings) {
                this.addMessage('bot', this.settings.welcome_message || 'Hi! How can I help you today?');
                this.showQuickReplies();
            }
            
            // Focus input
            setTimeout(() => {
                const input = document.getElementById('chatbotInput');
                if (input) input.focus();
            }, 100);
        },
        
        closeChat: function() {
            this.isOpen = false;
            const window = document.getElementById('chatbotWindow');
            const button = document.getElementById('chatbotButton');
            
            if (window) {
                window.classList.remove('active');
            }
            if (button) {
                button.classList.remove('active');
            }
        },
        
        sendMessage: function() {
            const input = document.getElementById('chatbotInput');
            if (!input) return;
            
            const message = input.value.trim();
            if (!message) return;
            
            // Add user message
            this.addMessage('user', message);
            input.value = '';
            
            // Show typing indicator
            this.showTyping();
            
            // Process message after short delay
            setTimeout(() => {
                this.hideTyping();
                this.processMessage(message);
            }, 1000);
        },
        
        processMessage: function(message) {
            const lowerMessage = message.toLowerCase().trim();
            
            // Find matching FAQ
            let matchedFAQ = null;
            for (const faq of this.faqs) {
                if (lowerMessage.includes(faq.keyword.toLowerCase())) {
                    matchedFAQ = faq;
                    break;
                }
            }
            
            // Check for quick reply keywords
            if (!matchedFAQ) {
                const quickReplyMap = {
                    'appointment': 'appointment',
                    'appointments': 'appointment',
                    'doctor': 'doctor',
                    'doctors': 'doctor',
                    'pharmacy': 'pharmacy',
                    'emergency': 'emergency',
                    'contact': 'contact',
                    'hours': 'hours'
                };
                
                for (const [key, value] of Object.entries(quickReplyMap)) {
                    if (lowerMessage.includes(key)) {
                        matchedFAQ = this.faqs.find(f => f.keyword === value);
                        break;
                    }
                }
            }
            
            if (matchedFAQ) {
                this.addMessage('bot', matchedFAQ.answer);
            } else {
                // Fallback message
                const fallback = this.settings?.fallback_message || 'Sorry, I\'m not sure. Please contact us.';
                this.addMessage('bot', fallback);
            }
            
            // Show quick replies again
            this.showQuickReplies();
        },
        
        addMessage: function(type, content) {
            const body = document.getElementById('chatbotBody');
            if (!body) return;
            
            const messageDiv = document.createElement('div');
            messageDiv.className = `chatbot-message ${type}`;
            
            const contentDiv = document.createElement('div');
            contentDiv.className = 'chatbot-message-content';
            contentDiv.textContent = content;
            
            messageDiv.appendChild(contentDiv);
            body.appendChild(messageDiv);
            
            // Scroll to bottom
            body.scrollTop = body.scrollHeight;
            
            // Store message
            this.messages.push({ type, content, timestamp: new Date() });
        },
        
        showTyping: function() {
            const body = document.getElementById('chatbotBody');
            if (!body) return;
            
            const typingDiv = document.createElement('div');
            typingDiv.className = 'chatbot-message bot';
            typingDiv.id = 'chatbotTyping';
            
            const typingContent = document.createElement('div');
            typingContent.className = 'chatbot-typing';
            typingContent.innerHTML = '<span></span><span></span><span></span>';
            
            typingDiv.appendChild(typingContent);
            body.appendChild(typingDiv);
            body.scrollTop = body.scrollHeight;
        },
        
        hideTyping: function() {
            const typing = document.getElementById('chatbotTyping');
            if (typing) {
                typing.remove();
            }
        },
        
        showQuickReplies: function() {
            const body = document.getElementById('chatbotBody');
            if (!body) return;
            
            // Remove existing quick replies
            const existing = body.querySelector('.chatbot-quick-replies');
            if (existing) existing.remove();
            
            const quickReplies = ['Appointments', 'Doctors', 'Pharmacy', 'Emergency', 'Contact'];
            
            const quickRepliesDiv = document.createElement('div');
            quickRepliesDiv.className = 'chatbot-quick-replies';
            
            quickReplies.forEach(reply => {
                const btn = document.createElement('button');
                btn.className = 'chatbot-quick-reply-btn';
                btn.textContent = reply;
                btn.addEventListener('click', () => {
                    const input = document.getElementById('chatbotInput');
                    if (input) {
                        input.value = reply.toLowerCase();
                        this.sendMessage();
                    }
                });
                quickRepliesDiv.appendChild(btn);
            });
            
            body.appendChild(quickRepliesDiv);
            body.scrollTop = body.scrollHeight;
        }
    };
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => Chatbot.init());
    } else {
        Chatbot.init();
    }
    
    // Make available globally
    window.Chatbot = Chatbot;
})();
