export function routerOsScriptFilename(routerId, mode = 'normal') {
    const id = String(routerId ?? '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 40) || 'router';
    const kind = ['normal', 'force', 'failover', 'watchdog'].includes(mode) ? mode : 'normal';
    // Never use .auto.rsc: uploading that filename can execute it automatically.
    return `vizbill-${id}-${kind}.rsc`;
}

export function downloadRouterOsScript(script, routerId, mode = 'normal') {
    if (typeof script !== 'string' || !script.trim()) return false;
    const text = script.replace(/\r\n?/g, '\n').trimEnd() + '\n';
    const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
    const link = document.createElement('a');
    try {
        link.href = url;
        link.download = routerOsScriptFilename(routerId, mode);
        document.body.appendChild(link);
        link.click();
    } finally {
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    return true;
}
