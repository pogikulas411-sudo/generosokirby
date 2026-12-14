import './alert.js';
import { BrowserQRCodeReader } from '@zxing/browser';

const themeChoices = document.querySelectorAll('[data-theme-choice]');
const savedTheme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';

themeChoices.forEach((choice) => {
    choice.checked = choice.value === savedTheme;
    choice.addEventListener('change', () => {
        if (!choice.checked) {
            return;
        }

        if (choice.value === 'dark') {
            document.documentElement.dataset.theme = 'dark';
        } else {
            delete document.documentElement.dataset.theme;
        }

        try {
            localStorage.setItem('cdo-theme', choice.value);
        } catch (error) {
            console.error('Unable to save the appearance preference.', error);
        }
    });
});

const sidebar = document.getElementById('dashboard-sidebar');
const sidebarToggle = document.getElementById('sidebar-toggle');
const sidebarLogoToggle = document.getElementById('sidebar-logo-toggle');
const mobileSidebarToggle = document.getElementById('sidebar-mobile-toggle');
const sidebarOverlay = document.getElementById('sidebar-overlay');
const dashboardContent = document.getElementById('dashboard-content');
const desktopViewport = window.matchMedia('(min-width: 1024px)');

if (sidebar && sidebarToggle && sidebarLogoToggle && mobileSidebarToggle && sidebarOverlay && dashboardContent) {
    const closeSidebar = () => {
        sidebar.classList.add('-translate-x-full');
        sidebarOverlay.classList.add('hidden');
        mobileSidebarToggle.setAttribute('aria-expanded', 'false');
        mobileSidebarToggle.setAttribute('aria-label', 'Open navigation');
        sidebarToggle.setAttribute('aria-expanded', 'false');
        sidebarToggle.setAttribute('aria-label', 'Open navigation');
    };

    const openSidebar = () => {
        sidebar.classList.remove('-translate-x-full');
        sidebarOverlay.classList.remove('hidden');
        mobileSidebarToggle.setAttribute('aria-expanded', 'true');
        mobileSidebarToggle.setAttribute('aria-label', 'Close navigation');
        sidebarToggle.setAttribute('aria-expanded', 'true');
        sidebarToggle.setAttribute('aria-label', 'Close navigation');
    };

    const setSidebarCollapsed = (collapsed) => {
        sidebar.classList.toggle('sidebar-collapsed', collapsed);
        dashboardContent.classList.toggle('sidebar-content-collapsed', collapsed);
        sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
        sidebarToggle.setAttribute('aria-label', 'Collapse sidebar');
        sidebarLogoToggle.setAttribute('aria-expanded', String(!collapsed));
    };

    sidebarToggle.addEventListener('click', () => {
        if (!desktopViewport.matches) {
            closeSidebar();

            return;
        }

        setSidebarCollapsed(true);
    });

    sidebarLogoToggle.addEventListener('click', () => setSidebarCollapsed(false));
    mobileSidebarToggle.addEventListener('click', openSidebar);
    sidebarOverlay.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !desktopViewport.matches && mobileSidebarToggle.getAttribute('aria-expanded') === 'true') {
            closeSidebar();
        }
    });

    desktopViewport.addEventListener('change', () => {
        if (desktopViewport.matches) {
            sidebar.classList.remove('-translate-x-full');
            sidebarOverlay.classList.add('hidden');
            mobileSidebarToggle.setAttribute('aria-expanded', 'false');
            mobileSidebarToggle.setAttribute('aria-label', 'Open navigation');
            sidebarToggle.setAttribute('aria-expanded', String(!sidebar.classList.contains('sidebar-collapsed')));
            sidebarToggle.setAttribute('aria-label', 'Collapse sidebar');

            return;
        }

        setSidebarCollapsed(false);
        closeSidebar();
    });
}

const profilePhotoInput = document.querySelector('[data-profile-photo-input]');
const profilePhotoPreview = document.getElementById('profile-photo-preview');
const profilePhotoFallback = document.getElementById('profile-photo-fallback');

if (profilePhotoInput && profilePhotoPreview && profilePhotoFallback) {
    let previewUrl = null;

    profilePhotoInput.addEventListener('change', () => {
        const selectedFile = profilePhotoInput.files?.[0];

        if (!selectedFile) {
            return;
        }

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(selectedFile);
        profilePhotoPreview.src = previewUrl;
        profilePhotoPreview.classList.remove('hidden');
        profilePhotoFallback.classList.add('hidden');
    });

    window.addEventListener('beforeunload', () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
    });
}

const scannerForm = document.querySelector('[data-qr-scanner-form]');

if (scannerForm) {
    const cameraPreview = document.querySelector('[data-camera-preview]');
    const cameraMessage = document.querySelector('[data-camera-message]');
    const scanResult = document.querySelector('[data-scan-result]');
    const codeInput = scannerForm.querySelector('[data-qr-code]');
    let cameraControls = null;
    let lastDetectedCode = null;
    let sendingScan = false;

    const stopCamera = () => {
        cameraControls?.stop();
        cameraControls = null;
    };

    const startCamera = async () => {
        if (scannerForm.dataset.scannerReady !== 'true') {
            cameraMessage.textContent = 'Camera is paused until an administrator configures exactly one active gate.';

            return;
        }

        if (!window.isSecureContext) {
            cameraMessage.textContent = 'Camera access is blocked because this address is not secure. Open the portal using HTTPS.';

            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            cameraMessage.textContent = 'This browser cannot access the camera. Open the portal in a supported mobile browser.';

            return;
        }

        try {
            const reader = new BrowserQRCodeReader();
            cameraControls = await reader.decodeFromConstraints(
                {
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                    },
                    audio: false,
                },
                cameraPreview,
                (result, error) => {
                    if (!result) {
                        lastDetectedCode = null;

                        if (error && error.name !== 'NotFoundException' && error.name !== 'ChecksumException' && error.name !== 'FormatException') {
                            console.error('Unable to decode a QR code from the camera.', error);
                        }

                        return;
                    }

                    const detectedCode = result.getText();

                    if (sendingScan || detectedCode === lastDetectedCode) {
                        return;
                    }

                    lastDetectedCode = detectedCode;
                    codeInput.value = detectedCode;
                    cameraMessage.textContent = 'QR code detected. Verifying this vehicle pass…';
                    scannerForm.dispatchEvent(new Event('submit', { cancelable: true }));
                },
            );
            cameraMessage.textContent = 'Camera ready. Keep the vehicle QR code inside the frame.';
        } catch (error) {
            console.error('Unable to start the QR scanner camera.', error);
            cameraMessage.textContent = error.name === 'NotAllowedError'
                ? 'Camera permission is blocked. Allow camera access for this site in your browser settings, then reload.'
                : 'The camera could not start. Check camera permission and make sure no other app is using it, then reload.';
            stopCamera();
        }
    };

    scannerForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        sendingScan = true;
        scanResult.textContent = 'Verifying pass…';

        try {
            const response = await fetch(scannerForm.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'ngrok-skip-browser-warning': '1',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: new FormData(scannerForm),
            });
            const contentType = response.headers.get('content-type') || '';

            if (!contentType.includes('application/json')) {
                throw new Error(response.status === 419
                    ? 'Your session expired. Reload the scanner page and sign in again.'
                    : `The server returned an unexpected response (${response.status}). Reload the scanner and try again.`);
            }

            const result = await response.json();

            if (!response.ok) {
                const validationMessage = Object.values(result.errors || {}).flat()[0];

                throw new Error(validationMessage || result.message || 'The pass could not be verified.');
            }

            scanResult.textContent = `${result.scan_result}: ${result.message}${result.plate_number ? ` (${result.plate_number})` : ''}`;
            scanResult.classList.toggle('text-emerald-700', result.access_status === 'granted');
            scanResult.classList.toggle('text-rose-700', result.access_status === 'denied');
            codeInput.value = '';
            cameraMessage.textContent = 'Camera ready. Keep the next vehicle QR code inside the frame.';
        } catch (error) {
            console.error('QR pass verification failed.', error);
            scanResult.textContent = error.message || 'The pass could not be verified.';
            scanResult.classList.add('text-rose-700');
        } finally {
            sendingScan = false;
        }
    });

    startCamera();
    window.addEventListener('beforeunload', stopCamera);
    window.addEventListener('pagehide', stopCamera);
}
