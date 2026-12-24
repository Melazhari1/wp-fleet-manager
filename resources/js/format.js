const relative = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

export function ago(date) {
    if (!date) return 'never';
    const seconds = (new Date(date) - Date.now()) / 1000;
    for (const [unit, size] of [['day', 86400], ['hour', 3600], ['minute', 60]]) {
        if (Math.abs(seconds) >= size) return relative.format(Math.round(seconds / size), unit);
    }
    return 'just now';
}

export function fullDate(date) {
    return date ? new Date(date).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' }) : '';
}

export function duration(from, to) {
    const seconds = Math.round((new Date(to) - new Date(from)) / 1000);
    return seconds >= 60 ? `${Math.floor(seconds / 60)} min ${seconds % 60} s` : `${seconds} s`;
}

export const activeStatuses = ['queued', 'running', 'rollback_queued'];

export const statuses = {
    queued: { label: 'Waiting', tone: 'busy' },
    running: { label: 'Running', tone: 'busy' },
    rollback_queued: { label: 'Rollback waiting', tone: 'busy' },
    succeeded: { label: 'Updated', tone: 'good' },
    rolled_back: { label: 'Rolled back', tone: 'warn' },
    failed: { label: 'Stopped, nothing changed', tone: 'warn' },
    rollback_failed: { label: 'Needs attention', tone: 'bad' },
    interrupted: { label: 'Interrupted', tone: 'bad' },
};
