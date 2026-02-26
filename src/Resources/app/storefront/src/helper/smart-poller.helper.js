export default class SmartPollerHelper {
    constructor(options = {}) {
        this.options = {
            baseInterval: 3000,
            hiddenInterval: 15000,
            maxInterval: 60000,
            errorBackoffFactor: 2,
            onTick: null,
            shouldContinue: null,
            onError: null,
            ...options,
        };

        this.isRunning = false;
        this.timeoutId = null;
        this.failureCount = 0;
        this.tickInFlight = false;
        this.payload = null;

        this.onVisibilityChange = this.handleVisibilityChange.bind(this);
    }

    start(payload) {
        this.stop();

        this.payload = payload;
        this.isRunning = true;
        this.failureCount = 0;

        if (typeof document !== 'undefined') {
            document.addEventListener('visibilitychange', this.onVisibilityChange);
        }

        this.scheduleNext(0);
    }

    stop() {
        this.isRunning = false;
        this.payload = null;
        this.failureCount = 0;
        this.tickInFlight = false;

        if (this.timeoutId) {
            window.clearTimeout(this.timeoutId);
            this.timeoutId = null;
        }

        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', this.onVisibilityChange);
        }
    }

    triggerNow() {
        if (!this.isRunning) {
            return;
        }

        this.scheduleNext(0);
    }

    handleVisibilityChange() {
        if (!this.isRunning || this.tickInFlight) {
            return;
        }

        if (!document.hidden) {
            this.scheduleNext(0);
        }
    }

    scheduleNext(delayMs) {
        if (!this.isRunning) {
            return;
        }

        if (this.timeoutId) {
            window.clearTimeout(this.timeoutId);
            this.timeoutId = null;
        }

        this.timeoutId = window.setTimeout(() => {
            this.timeoutId = null;
            this.runTick();
        }, Math.max(0, Number(delayMs) || 0));
    }

    runTick() {
        if (!this.isRunning || this.tickInFlight) {
            return;
        }

        if (typeof this.options.shouldContinue === 'function') {
            const shouldContinue = this.options.shouldContinue(this.payload);
            if (shouldContinue === false) {
                this.stop();

                return;
            }
        }

        this.tickInFlight = true;

        Promise.resolve()
            .then(() => this.options.onTick?.(this.payload))
            .then((result) => {
                this.tickInFlight = false;
                this.failureCount = 0;

                if (!this.isRunning) {
                    return;
                }

                if (result === false) {
                    this.stop();

                    return;
                }

                this.scheduleNext(this.getNextDelay());
            })
            .catch((error) => {
                this.tickInFlight = false;
                this.failureCount += 1;
                this.options.onError?.(error, this.payload);

                if (!this.isRunning) {
                    return;
                }

                this.scheduleNext(this.getNextDelay());
            });
    }

    getNextDelay() {
        const baseInterval = this.normalizeInterval(this.options.baseInterval, 3000);
        const hiddenInterval = this.normalizeInterval(this.options.hiddenInterval, Math.max(baseInterval * 4, 15000));
        const maxInterval = this.normalizeInterval(this.options.maxInterval, Math.max(baseInterval * 10, 60000));
        const backoffFactor = Number(this.options.errorBackoffFactor) > 1 ? Number(this.options.errorBackoffFactor) : 2;

        let interval = typeof document !== 'undefined' && document.hidden ? hiddenInterval : baseInterval;

        if (this.failureCount > 0) {
            interval *= backoffFactor ** this.failureCount;
        }

        return Math.min(interval, maxInterval);
    }

    normalizeInterval(value, fallback) {
        const numericValue = Number.parseInt(`${value}`, 10);

        return Number.isFinite(numericValue) && numericValue >= 250 ? numericValue : fallback;
    }
}
