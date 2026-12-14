// Medien-Dialoge für alle Content-Redaktionseingaben (Seitenblöcke, Collections, Veranstaltungen,
// Vorlagen, Logo): „Bild auswählen“ bzw. „Datei auswählen“ (Linkziele wie der Handlungsaufruf)
// zeigen wie in der Mediathek links den Ordnerbaum unter `/uploads` und rechts die Bilder bzw.
// Dateien des gewählten Ordners — inklusive Hochladen in den gewählten Ordner (dafür sind
// Mediathek-Bearbeitungsrechte nötig; ohne sie gehen Bilder wie bisher in den Ordner `media`,
// siehe `LocalImageStorage`, beliebige Dateien lassen sich dann nicht hochladen). Fest
// dimensioniertes Overlay mit eigenen Scrollbereichen für Baum und Raster.

import {element, field, formMessage, request, toast} from '../core.js';
import {emptyState, searchField, treeLayout} from './ui.js';
import {canEditModule} from './session.js';
import {ACCEPTED_FILE_TYPES, ACCEPTED_IMAGE_TYPES, folderLabel, formatFileSize, pickFiles, previewSrc, slugifyFolderName, webpToggle} from './media.js';

const TREE_LAYOUT = {storageKey: 'waldbad.admin.tree-width.media-picker', defaultWidth: 'minmax(13rem, 17rem)'};

const mediaPickerDialog = (eyebrowText, title) => {
    const dialog = element('dialog', {className: 'media-dialog'});
    const close = element('button', {className: 'text-button', text: 'Schließen', attributes: {type: 'button'}});
    close.addEventListener('click', () => dialog.close());
    dialog.append(
        element('header', {className: 'media-dialog-header', children: [
            element('div', {children: [element('p', {className: 'eyebrow', text: eyebrowText}), element('h2', {text: title})]}),
            close,
        ]}),
    );
    dialog.addEventListener('close', () => dialog.remove());

    return dialog;
};

const mediaDetailsRow = (...parts) => element('small', {text: parts.filter(Boolean).join(' · ')});

const MEDIA_FILE_TYPE_LABEL = (file) => (file.url.split('.').pop() || 'Datei').toUpperCase();

const PICKER_TEXTS = {
    image: {title: 'Bild auswählen', titleMultiple: 'Bilder auswählen', plural: 'Bildern', loading: 'Bilder werden geladen …', search: 'Bildname, Quelle oder Ordner suchen …', upload: 'Bild', uploadMultiple: 'Bilder', none: 'Kein Bild entspricht der Suche.', empty: 'keine Bilder', region: 'Bilder'},
    file: {title: 'Datei auswählen', titleMultiple: 'Dateien auswählen', plural: 'Dateien', loading: 'Dateien werden geladen …', search: 'Dateiname, Quelle oder Ordner suchen …', upload: 'Datei', uploadMultiple: 'Dateien', none: 'Keine Datei entspricht der Suche.', empty: 'keine Dateien', region: 'Dateien'},
};

/**
 * Mediathek-Overlay mit Ordnerbaum. `kind` = `image` zeigt nur Bilder, `file` alle Dateien.
 * `onSelect(file)` übernimmt die Auswahl; `getUploadSource` liefert für den Upload die im
 * Content-Formular gepflegte Bildquelle. Mit `multiple` lassen sich mehrere Einträge (auch über
 * Ordner hinweg) markieren bzw. mehrere Dateien auf einmal hochladen; `onSelect` erhält dann
 * eine Liste in Auswahlreihenfolge.
 */
const openMediaPicker = async ({kind, onSelect, getUploadSource = null, multiple = false}) => {
    const texts = PICKER_TEXTS[kind];
    const imagesOnly = kind === 'image';
    const editable = canEditModule('media_library');
    const dialog = mediaPickerDialog('Mediathek', multiple ? texts.titleMultiple : texts.title);
    dialog.classList.add('media-picker-dialog');
    const selection = new Map();
    const confirmSelection = element('button', {className: 'button', text: 'Auswahl übernehmen', attributes: {type: 'button'}});
    const updateConfirmSelection = () => {
        confirmSelection.disabled = selection.size === 0;
        confirmSelection.textContent = selection.size ? `${selection.size} übernehmen` : 'Auswahl übernehmen';
    };
    confirmSelection.addEventListener('click', () => {
        dialog.close();
        onSelect([...selection.values()]);
    });
    updateConfirmSelection();
    const chooseImage = (image) => {
        dialog.close();
        onSelect(multiple ? [image] : image);
    };

    let folder = 'media';
    let folders = [];
    let files = [];
    let loadError = null;
    let includeSubfolders = false;
    let searchTerm = '';

    const folderHeading = element('h3', {text: folderLabel(folder)});
    const countLabel = element('span', {className: 'media-library-count', text: texts.loading});
    const grid = element('div', {className: 'media-grid media-library-grid media-picker-grid', children: [emptyState(texts.loading)]});
    const search = searchField(texts.search, '', (value) => {
        searchTerm = value;
        renderContent();
    });
    const recursive = element('input', {attributes: {type: 'checkbox'}});
    recursive.addEventListener('change', () => {
        includeSubfolders = recursive.checked;
        reload();
    });
    const recurseToggle = element('label', {className: 'check-field', children: [recursive, element('span', {text: 'Unterordner einbeziehen'})]});

    const uploadLabel = multiple ? texts.uploadMultiple : texts.upload;
    const uploadButton = element('button', {className: 'button', text: editable ? `＋ ${uploadLabel} hier hochladen` : `${uploadLabel} hochladen`, attributes: {type: 'button'}});
    // Ohne Mediathek-Recht gibt es nur den Bild-Upload nach /uploads/media.
    uploadButton.hidden = !editable && !imagesOnly;
    // Bildquelle aus dem aufrufenden Formular mitliefern, damit sie wie beim bisherigen
    // Formular-Upload direkt in der Medienbibliothek landet.
    const uploadSource = () => (typeof getUploadSource === 'function' ? getUploadSource() : '') ?? '';
    let convertToWebp = true;
    const convertToggle = webpToggle(convertToWebp, (checked) => { convertToWebp = checked; });
    const uploadFile = (file) => {
        const body = new FormData();
        body.append('convertToWebp', convertToWebp ? '1' : '0');
        if (editable) {
            body.append('folder', folder);
            body.append('source', uploadSource());
            body.append('file', file);
            return request('/api/admin/v1/media-library', {method: 'POST', body});
        }
        body.append('image', file);
        body.append('source', uploadSource());
        return request('/api/admin/v1/media/images', {method: 'POST', body});
    };
    uploadButton.addEventListener('click', async () => {
        const picked = await pickFiles(imagesOnly ? ACCEPTED_IMAGE_TYPES : ACCEPTED_FILE_TYPES, multiple);
        if (!picked.length) return;
        uploadButton.disabled = true;
        const uploaded = [];
        for (const [index, file] of picked.entries()) {
            if (picked.length > 1) uploadButton.textContent = `Lade hoch … ${index + 1} / ${picked.length}`;
            try {
                uploaded.push(await uploadFile(file));
            } catch (error) {
                toast(`${file.name}: ${error.message}`, 'error');
            }
        }
        uploadButton.textContent = editable ? `＋ ${uploadLabel} hier hochladen` : `${uploadLabel} hochladen`;
        uploadButton.disabled = false;
        if (!uploaded.length) return;
        dialog.close();
        toast(uploaded.length === 1 ? `„${uploaded[0].originalName}“ wurde hochgeladen.` : `${uploaded.length} Dateien wurden hochgeladen.`);
        // Bereits markierte Einträge bleiben Teil der Auswahl, die neuen Uploads kommen dahinter.
        onSelect(multiple ? [...selection.values(), ...uploaded] : uploaded[0]);
    });

    /*
     * Unterordner anlegen (Mediathek-Berechtigung, Dialog-Ebene statt Rechtsklick, weil der
     * Kontextmenü-Ansatz an die Mediathek-Seite und nicht in den Overlay-Dialog gebunden ist).
     */
    const openCreateFolderDialog = (parentPath) => {
        const formDialog = element('dialog', {className: 'confirm-dialog'});
        const name = field('Ordnername', 'media-picker-folder-name');
        const input = name.querySelector('input');
        input.required = true;
        input.maxLength = 60;
        const preview = element('small', {text: `${folderLabel(parentPath)}/…`});
        input.addEventListener('input', () => {
            preview.textContent = `${folderLabel(parentPath)}/${slugifyFolderName(input.value) || '…'}`;
        });
        const message = formMessage();
        const cancel = element('button', {className: 'secondary-button', text: 'Abbrechen', attributes: {type: 'button'}});
        const submit = element('button', {className: 'button', text: 'Ordner anlegen', attributes: {type: 'submit'}});
        const form = element('form', {className: 'confirm-dialog-content', children: [
            element('p', {className: 'eyebrow', text: 'Neuer Ordner'}),
            element('h2', {text: `Ordner in ${folderLabel(parentPath)} anlegen`}),
            name,
            preview,
            element('small', {text: 'Der Name wird Teil der Datei-Adresse: Kleinbuchstaben, Ziffern und Bindestriche; Umlaute werden umgeschrieben.'}),
            message,
            element('div', {className: 'confirm-dialog-actions', children: [cancel, submit]}),
        ]});
        cancel.addEventListener('click', () => formDialog.close());
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            submit.disabled = true;
            try {
                const created = await request('/api/admin/v1/media-library/folders', {
                    method: 'POST',
                    body: JSON.stringify({parentPath, name: slugifyFolderName(input.value)}),
                });
                formDialog.close();
                toast(`Der Ordner ${folderLabel(created.path)} wurde angelegt.`);
                await reloadFolders(created.path);
                await reload();
            } catch (error) {
                message.textContent = error.message;
                submit.disabled = false;
            }
        });
        formDialog.addEventListener('close', () => formDialog.remove());
        formDialog.append(form);
        document.body.append(formDialog);
        formDialog.showModal();
        input.focus();
    };

    convertToggle.hidden = uploadButton.hidden;
    const headerActions = element('div', {className: 'media-picker-header-actions', children: [...(multiple ? [confirmSelection] : []), convertToggle, uploadButton]});
    if (editable) {
        const createFolderButton = element('button', {className: 'secondary-button', text: 'Unterordner …', attributes: {type: 'button'}});
        createFolderButton.addEventListener('click', () => openCreateFolderDialog(folder));
        headerActions.append(createFolderButton);
    }

    const content = element('section', {className: 'tree-content media-picker-content', attributes: {'aria-label': texts.region}, children: [
        element('header', {className: 'tree-content-header media-picker-header', children: [
            element('div', {className: 'media-picker-info', children: [
                folderHeading,
                ...(editable || !imagesOnly ? [] : [element('small', {text: 'Ohne Mediathek-Recht wird der Upload immer im Ordner /uploads/media gespeichert.'})]),
            ]}),
            headerActions,
        ]}),
        element('div', {className: 'media-library-toolbar', children: [search, recurseToggle, countLabel]}),
        grid,
    ]});
    const treePanel = element('aside', {className: 'tree-panel', attributes: {'aria-label': 'Mediathek-Ordner'}});
    dialog.append(treeLayout(treePanel, content, TREE_LAYOUT));
    document.body.append(dialog);
    dialog.showModal();

    const imageCard = (image) => {
        const choose = element('button', {className: 'secondary-button full', text: 'Auswählen', attributes: {type: 'button'}});
        const card = element('article', {className: 'media-card'});
        if (multiple) {
            const renderSelected = () => {
                const selected = selection.has(image.url);
                card.classList.toggle('selected', selected);
                choose.textContent = selected ? '✓ Ausgewählt' : 'Auswählen';
                choose.setAttribute('aria-pressed', String(selected));
            };
            choose.addEventListener('click', () => {
                if (selection.has(image.url)) selection.delete(image.url);
                else selection.set(image.url, image);
                renderSelected();
                updateConfirmSelection();
            });
            renderSelected();
        } else {
            choose.addEventListener('click', () => chooseImage(image));
        }

        card.append(...[
            element('div', {className: 'media-card-preview', children: [image.isImage
                ? element('img', {attributes: {src: previewSrc(image), alt: '', loading: 'lazy'}})
                : element('span', {className: 'media-file-type', text: MEDIA_FILE_TYPE_LABEL(image)})]}),
            element('strong', {text: image.originalName, attributes: {title: image.originalName}}),
            mediaDetailsRow(image.width && image.height ? `${image.width} × ${image.height} px` : null, formatFileSize(image.size)),
            ...(includeSubfolders ? [mediaDetailsRow(`📁 ${folderLabel(image.folder)}`)] : []),
            ...(image.source ? [element('small', {className: 'media-card-source', text: `Quelle: ${image.source}`})] : []),
            choose,
        ]);

        return card;
    };

    const renderContent = () => {
        folderHeading.textContent = folderLabel(folder);
        const term = searchTerm.trim().toLowerCase();
        const images = imagesOnly ? files.filter((item) => item.isImage) : files;
        const visible = images.filter((item) => !term
            || [item.originalName, item.url, item.source || '', item.folder].some((value) => value.toLowerCase().includes(term)));
        countLabel.textContent = `${visible.length} von ${images.length} ${texts.plural}`;
        grid.replaceChildren(...(loadError
            ? [emptyState(loadError)]
            : visible.length
                ? visible.map(imageCard)
                : [emptyState(images.length ? texts.none : `Der Ordner ${folderLabel(folder)} enthält ${texts.empty}.`)]));
    };

    const renderTree = () => {
        const childrenOf = (parentPath) => folders.filter((entry) => entry.parentPath === parentPath);
        const node = (path, name, count) => {
            const button = element('button', {
                className: `tree-item${path === folder ? ' active' : ''}`,
                attributes: {type: 'button', title: folderLabel(path), ...(path === folder ? {'aria-current': 'true'} : {})},
                children: [
                    element('span', {className: 'tree-item-icon', text: path === folder ? '📂' : '📁', attributes: {'aria-hidden': 'true'}}),
                    element('span', {className: 'tree-item-name', text: name}),
                    ...(count ? [element('span', {className: 'tree-item-count', text: String(count)})] : []),
                ],
            });
            button.addEventListener('click', () => {
                folder = path;
                reload();
            });
            const children = childrenOf(path);

            return element('li', {children: [button, ...(children.length ? [element('ul', {children: children.map((child) => node(child.path, child.name, child.fileCount))})] : [])]});
        };

        treePanel.replaceChildren(element('ul', {children: [node('', 'uploads', 0)]}));
    };

    const reloadFolders = async (selectedPath) => {
        folders = (await request('/api/admin/v1/media-library/folders')).items;
        if (selectedPath !== undefined && selectedPath !== null) {
            folder = selectedPath;
        } else if (folder !== '' && !folders.some((entry) => entry.path === folder)) {
            // Der gewählte Startordner existiert (noch) nicht — mit dem Wurzelordner starten.
            folder = '';
        }
        renderTree();
    };

    const reload = async () => {
        loadError = null;
        const query = new URLSearchParams({folder, recursive: includeSubfolders ? '1' : '0'});
        try {
            files = (await request(`/api/admin/v1/media-library?${query}`)).items;
        } catch (error) {
            files = [];
            if (folder !== '') {
                // Der gewählte Ordner ist zwischenzeitlich weggefallen — zurück zum Wurzelordner.
                folder = '';
                await reloadFolders(folder);
                await reload();
                return;
            }
            loadError = error.message;
        }
        renderTree();
        renderContent();
    };

    try {
        await reloadFolders();
        await reload();
        search.querySelector('input').focus();
    } catch (error) {
        loadError = error.message;
        renderContent();
    }
};

const openImagePicker = (onSelect, {getUploadSource = null} = {}) => openMediaPicker({kind: 'image', onSelect, getUploadSource});

// Mehrfachauswahl bzw. -upload von Bildern, z. B. für die weiteren Bilder einer Veranstaltung.
const openImagesPicker = (onSelect) => openMediaPicker({kind: 'image', onSelect, multiple: true});

// Dateiauswahl für Linkziele wie den Handlungsaufruf — gleiches Overlay, aber alle Dateitypen.
const openMediaFilePicker = (onSelect) => openMediaPicker({kind: 'file', onSelect});

export {openImagePicker, openImagesPicker, openMediaFilePicker};
