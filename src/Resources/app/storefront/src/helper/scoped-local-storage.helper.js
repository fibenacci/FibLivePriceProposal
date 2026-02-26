export default class ScopedLocalStorageHelper {
    constructor(namespace) {
        this.namespace = namespace || 'fib';
    }

    makeKey(key) {
        return `${this.namespace}:${key}`;
    }

    setString(key, value) {
        if (!key || !this.isStorageAvailable() || typeof value !== 'string') {
            return false;
        }

        try {
            window.localStorage.setItem(this.makeKey(key), value);

            return true;
        } catch (_error) {
            return false;
        }
    }

    getString(key) {
        if (!key || !this.isStorageAvailable()) {
            return null;
        }

        try {
            return window.localStorage.getItem(this.makeKey(key));
        } catch (_error) {
            return null;
        }
    }

    setJson(key, value) {
        if (!key) {
            return false;
        }

        try {
            return this.setString(key, JSON.stringify(value));
        } catch (_error) {
            return false;
        }
    }

    getJson(key) {
        const rawValue = this.getString(key);
        if (!rawValue) {
            return null;
        }

        try {
            return JSON.parse(rawValue);
        } catch (_error) {
            return null;
        }
    }

    remove(key) {
        if (!key || !this.isStorageAvailable()) {
            return false;
        }

        try {
            window.localStorage.removeItem(this.makeKey(key));

            return true;
        } catch (_error) {
            return false;
        }
    }

    isStorageAvailable() {
        return typeof window !== 'undefined' && Boolean(window.localStorage);
    }
}
