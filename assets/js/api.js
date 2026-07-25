/**
 * HR Management System - API Client & Utilities
 */

const API_BASE = '/hrSystem/api.php';

class ApiClient {
    constructor() {
        this.token = localStorage.getItem('hr_token');
        this.user = JSON.parse(localStorage.getItem('hr_user') || 'null');
    }

    setAuth(token, user) {
        this.token = token;
        this.user = user;
        localStorage.setItem('hr_token', token);
        localStorage.setItem('hr_user', JSON.stringify(user));
    }

    clearAuth() {
        this.token = null;
        this.user = null;
        localStorage.removeItem('hr_token');
        localStorage.removeItem('hr_user');
    }

    isLoggedIn() {
        return !!this.token && !!this.user;
    }

    async request(method, endpoint, body = null, isFormData = false) {
        const headers = {};
        if (this.token) {
            headers['Authorization'] = `Bearer ${this.token}`;
        }
        if (!isFormData) {
            headers['Content-Type'] = 'application/json';
        }

        const config = { method, headers };
        if (body) {
            config.body = isFormData ? body : JSON.stringify(body);
        }

        try {
            const response = await fetch(`${API_BASE}${endpoint}`, config);
            const contentType = response.headers.get('content-type');

            if (contentType && contentType.includes('text/csv')) {
                return await response.blob();
            }

            const data = await response.json();

            if (!response.ok) {
                if (response.status === 401) {
                    this.clearAuth();
                    window.location.href = '/';
                    return;
                }
                throw new Error(data.message || 'Request failed');
            }

            return data;
        } catch (error) {
            if (error.message === 'Failed to fetch') {
                throw new Error('Network error. Please check your connection.');
            }
            throw error;
        }
    }

    get(endpoint) { return this.request('GET', endpoint); }
    post(endpoint, body) { return this.request('POST', endpoint, body); }
    put(endpoint, body) { return this.request('PUT', endpoint, body); }
    delete(endpoint) { return this.request('DELETE', endpoint); }
}

const api = new ApiClient();

// ============================================================
// Utility Functions
// ============================================================
function formatDate(dateStr) {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

function formatDateTime(dateStr) {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function formatTime(dateStr) {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    return d.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

function getInitials(name) {
    return name.split(' ').map(n => n[0]).join('').toUpperCase().substring(0, 2);
}

function statusBadge(status) {
    const labels = {
        active: 'Active', inactive: 'Inactive',
        terminated: 'Terminated', resigned: 'Resigned', suspended: 'Suspended',
        pending: 'Pending', approved: 'Approved', rejected: 'Rejected',
        first_warning: '1st Warning', second_warning: '2nd Warning',
        final_warning: 'Final Warning'
    };
    return `<span class="badge-status badge-${status}">${labels[status] || status}</span>`;
}

function leaveTypeLabel(type) {
    return type === 'annual' ? 'Annual Leave' : 'Sick Leave';
}

// Toast notifications
function showToast(message, type = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(100%)';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

// Modal helpers
function openModal(id) {
    document.getElementById(id).classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

// Clock updater
let clockInterval;
function startClock(elementId) {
    function updateClock() {
        const now = new Date();
        const el = document.getElementById(elementId);
        if (el) {
            el.textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        }
    }
    updateClock();
    clockInterval = setInterval(updateClock, 1000);
}

// Session duration timer
let sessionInterval;
function startSessionTimer(punchInTime) {
    function updateDuration() {
        const punchIn = new Date(punchInTime);
        const now = new Date();
        const diff = Math.floor((now - punchIn) / 1000);
        const hours = Math.floor(diff / 3600);
        const minutes = Math.floor((diff % 3600) / 60);
        const seconds = diff % 60;
        const el = document.getElementById('session-duration');
        if (el) {
            el.textContent = `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
        }
    }
    updateDuration();
    sessionInterval = setInterval(updateDuration, 1000);
}

function stopTimers() {
    clearInterval(clockInterval);
    clearInterval(sessionInterval);
}
