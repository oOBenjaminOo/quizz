'use strict';

function renderQuizQr(container, link, logoId, logoSize, width = 256) {
    const size = Math.min(30, Math.max(10, Number(logoSize) || 22));
    const options = {
        width, height: width, margin: 18, data: link,
        qrOptions: { errorCorrectionLevel: 'H' },
        dotsOptions: { color: '#0f172a', type: 'rounded' },
        cornersSquareOptions: { color: '#173455', type: 'extra-rounded' },
        backgroundOptions: { color: '#ffffff' },
        imageOptions: { hideBackgroundDots: true, imageSize: size / 100, margin: 4 },
    };
    if (logoId === 'default') {
        options.image = 'images/quizz-icon.png?v=2';
    } else if (Number(logoId) > 0) {
        options.image = 'ajax/qr.php?id=' + encodeURIComponent(logoId);
    }
    container.replaceChildren();
    new QRCodeStyling(options).append(container);
}
