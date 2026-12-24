export function applyDeviceScale(componentName = '', pageProps = {}) {
    if (typeof document === 'undefined') return;
    const isAuth = componentName.startsWith('Auth/') || componentName.startsWith('Public/') || componentName === 'CustomerArea/Isolated';
    const isSalesPortal = componentName.startsWith('Affiliate/') || pageProps.affiliatePortal === true;
    document.body.classList.toggle('auth-device-scale', isAuth || isSalesPortal);
    document.body.classList.toggle('auth-app-scale', !isAuth && !isSalesPortal);
    document.body.classList.toggle('workspace-ui-page', !isAuth && !isSalesPortal);
    document.body.style.removeProperty('zoom');
}
