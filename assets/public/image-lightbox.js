// Vollbildansicht für Bildfolgen (z. B. Hauptbild und weitere Bilder einer Veranstaltung): Blättern
// per Pfeiltasten, Buttons oder Wischgeste, Schließen per Escape, ×-Button oder Klick neben das Bild.

import {element} from '../core.js';

const SWIPE_THRESHOLD_PX = 50;

/** @param {{url: string, alt: string|null}[]} images */
const openImageLightbox = (images, startIndex = 0) => {
    if (!images.length) return;
    let index = Math.min(Math.max(startIndex, 0), images.length - 1);
    const multiple = images.length > 1;

    const image = element('img', {className: 'image-lightbox-image'});
    const caption = element('figcaption', {className: 'image-lightbox-caption'});
    const close = element('button', {className: 'image-lightbox-close', text: '×', attributes: {type: 'button', 'aria-label': 'Vollbild schließen'}});
    const previous = element('button', {className: 'image-lightbox-nav previous', text: '‹', attributes: {type: 'button', 'aria-label': 'Vorheriges Bild'}});
    const next = element('button', {className: 'image-lightbox-nav next', text: '›', attributes: {type: 'button', 'aria-label': 'Nächstes Bild'}});
    previous.hidden = !multiple;
    next.hidden = !multiple;
    const figure = element('figure', {className: 'image-lightbox-figure', children: [image, caption]});
    const dialog = element('dialog', {
        className: 'image-lightbox',
        attributes: {'aria-label': 'Bild im Vollbild'},
        children: [figure, previous, next, close],
    });

    const preload = (url) => { new Image().src = url; };
    const show = (target) => {
        index = (target + images.length) % images.length;
        const current = images[index];
        image.src = current.url;
        image.alt = current.alt || '';
        const counter = multiple ? `${index + 1} / ${images.length}` : '';
        caption.textContent = [counter, current.alt || ''].filter(Boolean).join(' · ');
        caption.hidden = caption.textContent === '';
        if (multiple) {
            preload(images[(index + 1) % images.length].url);
            preload(images[(index - 1 + images.length) % images.length].url);
        }
    };

    previous.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    close.addEventListener('click', () => dialog.close());
    // Klick auf den abgedunkelten Hintergrund (Dialog selbst oder Rahmen um das Bild) schließt.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target === figure) dialog.close();
    });
    dialog.addEventListener('keydown', (event) => {
        if (!multiple) return;
        if (event.key === 'ArrowLeft') show(index - 1);
        else if (event.key === 'ArrowRight') show(index + 1);
        else return;
        event.preventDefault();
    });
    let touchStartX = null;
    dialog.addEventListener('touchstart', (event) => {
        touchStartX = event.touches.length === 1 ? event.touches[0].clientX : null;
    }, {passive: true});
    dialog.addEventListener('touchend', (event) => {
        if (touchStartX === null || !multiple) return;
        const deltaX = event.changedTouches[0].clientX - touchStartX;
        touchStartX = null;
        if (Math.abs(deltaX) >= SWIPE_THRESHOLD_PX) show(deltaX < 0 ? index + 1 : index - 1);
    });
    const opener = document.activeElement;
    dialog.addEventListener('close', () => {
        dialog.remove();
        if (opener instanceof HTMLElement) opener.focus();
    });

    show(index);
    document.body.append(dialog);
    dialog.showModal();
    close.focus();
};

export {openImageLightbox};
