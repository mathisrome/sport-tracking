// A clock the test moves (Page::installClock()): it runs with the real one, and jumps on demand. Only what the
// app counts time with: Date, performance.now() and the timers.
(() => {
    if (window.browserTestClock) {
        return;
    }
    const NativeDate = Date;
    const nativeNow = performance.now.bind(performance);
    const nativeSetTimeout = setTimeout.bind(window);
    const nativeClearTimeout = clearTimeout.bind(window);
    const origin = NativeDate.now() - nativeNow();
    const timers = new Map();
    let offset = 0;
    let nextId = 1_000_000; // Out of the way of the ids given before.
    const now = () => nativeNow() + offset;

    const plan = (timer) => {
        timer.native = nativeSetTimeout(() => fire(timer), Math.max(0, timer.at - now()));
    };
    const fire = (timer) => {
        if (!timers.has(timer.id)) {
            return;
        }
        nativeClearTimeout(timer.native);
        if (timer.every === null) {
            timers.delete(timer.id);
        } else {
            timer.at = now() + timer.every;
            plan(timer);
        }
        timer.callback(...timer.args);
    };
    const add = (callback, delay, args, repeat) => {
        const wait = Math.max(0, Number(delay) || 0);
        const timer = { id: nextId++, callback, args, at: now() + wait, every: repeat ? Math.max(1, wait) : null };
        timers.set(timer.id, timer);
        plan(timer);

        return timer.id;
    };
    const remove = (id) => {
        const timer = timers.get(id);
        if (timer) {
            nativeClearTimeout(timer.native);
            timers.delete(id);
        } else {
            nativeClearTimeout(id);
        }
    };

    window.setTimeout = (callback, delay, ...args) => add(callback, delay, args, false);
    window.setInterval = (callback, delay, ...args) => add(callback, delay, args, true);
    window.clearTimeout = remove;
    window.clearInterval = remove;
    performance.now = now;
    window.Date = class extends NativeDate {
        constructor(...args) {
            super(...(args.length > 0 ? args : [Math.floor(origin + now())]));
        }

        static now() {
            return Math.floor(origin + now());
        }
    };

    const due = (until) => [...timers.values()].filter(({ at }) => at <= until).sort((a, b) => a.at - b.at)[0];
    const breathe = () => new Promise((resolve) => nativeSetTimeout(resolve));
    window.browserTestClock = {
        /** Every timer due in the next `duration` ms fires at its own time. */
        async run(duration) {
            const end = now() + duration;
            for (let timer = due(end); timer; timer = due(end)) {
                offset += Math.max(0, timer.at - now());
                fire(timer);
                await breathe();
            }
            offset += Math.max(0, end - now());
        },
        /** The page asleep for `duration` ms: at its return, the timers due meanwhile fire once. */
        async sleep(duration) {
            offset += duration;
            const late = [...timers.values()].filter(({ at }) => at <= now()).sort((a, b) => a.at - b.at);
            for (const timer of late) {
                fire(timer);
                await breathe();
            }
        },
    };
})();
