import './bootstrap.js';
import '@hotwired/turbo';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';
import './styles/layout.css';

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');

const toggleButtonsBound = new WeakSet();
const draggableItemsBound = new WeakSet();
const sortableListsBound = new WeakSet();
const floatingFormsBound = new WeakSet();
const inlineEditableElements = new WeakSet();
const backlogToBoardItemsBound = new WeakSet();
const boardDropTargetsBound = new WeakSet();

const initializeInteractions = () => {
    bindToggles();
    bindDraggableBacklog();
    bindBoardColumnDrag();
    bindDraggableForm();
    bindInlineEditing();
    bindBacklogDragToBoards();
};

document.addEventListener('turbo:render', initializeInteractions);
document.addEventListener('turbo:load', initializeInteractions);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeInteractions);
} else {
    initializeInteractions();
}

function bindToggles() {
    document.querySelectorAll('[data-toggle]').forEach((toggleButton) => {
        if (toggleButtonsBound.has(toggleButton)) {
            return;
        }
        toggleButtonsBound.add(toggleButton);

        const target = toggleButton.getAttribute('data-toggle');
        if (!target) {
            return;
        }

        const panel = document.querySelector(`[data-target="${target}"]`);
        if (!panel) {
            return;
        }

        toggleButton.addEventListener('click', () => {
            const isOpen = panel.classList.toggle('is-open');
            toggleButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            if (isOpen) {
                const input = panel.querySelector('input, textarea, select');
                if (input) {
                    input.focus();
                }
            }
        });
    });
}

function bindDraggableBacklog() {
    const list = document.querySelector('[data-sortable="backlog"]');
    if (!list) return;

    const reorderUrl = list.dataset.reorderUrl;
    if (!reorderUrl) return;

    let placeholder = null;

    const items = () => Array.from(list.querySelectorAll('[data-task-id]'));

    const getDragAfterElement = (y) => {
        const draggableElements = items().filter(
            (item) => !item.classList.contains('dragging') && item !== placeholder
        );
        return draggableElements.reduce(
            (closest, child) => {
                const box = child.getBoundingClientRect();
                const offset = y - box.top - box.height / 2;
                if (offset < 0 && offset > closest.offset) {
                    return { offset, element: child };
                }
                return closest;
            },
            { offset: Number.NEGATIVE_INFINITY, element: null }
        ).element;
    };

    items().forEach((item) => {
        if (draggableItemsBound.has(item)) {
            return;
        }
        draggableItemsBound.add(item);

        item.addEventListener('dragstart', () => {
            item.classList.add('dragging');
            placeholder = document.createElement('li');
            placeholder.className = 'task-list__placeholder';
            placeholder.style.height = '0px';
            if (item.nextSibling) {
                list.insertBefore(placeholder, item.nextSibling);
            } else {
                list.appendChild(placeholder);
            }
        });
        item.addEventListener('dragend', () => {
            item.classList.remove('dragging');
            if (placeholder) {
                placeholder.remove();
                placeholder = null;
            }
            sendOrder();
        });
    });

    const sendOrder = () => {
        const order = items().map((el) => Number(el.dataset.taskId));
        fetch(reorderUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order }),
        }).catch((error) => console.error('Reorder failed', error));
    };

    if (!sortableListsBound.has(list)) {
        list.addEventListener('dragover', (event) => {
            event.preventDefault();
            const afterElement = getDragAfterElement(event.clientY);
            const dragging = list.querySelector('.dragging');
            if (!dragging) return;
            if (afterElement == null) {
                list.appendChild(placeholder ?? dragging);
            } else {
                list.insertBefore(placeholder ?? dragging, afterElement);
            }
            if (placeholder) {
                list.insertBefore(dragging, placeholder);
            }
        });
        sortableListsBound.add(list);
    }
}

function bindBoardColumnDrag() {
    const lists = document.querySelectorAll('[data-sortable="board-column"]');
    if (!lists.length) return;

    let placeholder = null;
    let sourceList = null;

    const getItems = (list) => Array.from(list.querySelectorAll('[data-task-id]'));

    const getDragAfterElement = (list, y) => {
        const draggableElements = getItems(list).filter(
            (item) => !item.classList.contains('dragging') && item !== placeholder
        );
        return draggableElements.reduce(
            (closest, child) => {
                const box = child.getBoundingClientRect();
                const offset = y - box.top - box.height / 2;
                if (offset < 0 && offset > closest.offset) {
                    return { offset, element: child };
                }
                return closest;
            },
            { offset: Number.NEGATIVE_INFINITY, element: null }
        ).element;
    };

    const sendOrder = (list) => {
        const reorderUrl = list.dataset.reorderUrl;
        if (!reorderUrl) return;

        const order = getItems(list).map((el) => Number(el.dataset.taskId));
        fetch(reorderUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order }),
        }).catch((error) => console.error('Reorder failed', error));
    };

    lists.forEach((list) => {
        getItems(list).forEach((item) => {
            if (draggableItemsBound.has(item)) {
                return;
            }
            draggableItemsBound.add(item);

            item.addEventListener('dragstart', () => {
                sourceList = item.closest('[data-sortable="board-column"]');
                item.classList.add('dragging');
                placeholder = document.createElement('li');
                placeholder.className = 'task-list__placeholder';
                const { height } = item.getBoundingClientRect();
                placeholder.style.height = `${height}px`;
                if (item.nextSibling) {
                    sourceList.insertBefore(placeholder, item.nextSibling);
                } else {
                    sourceList.appendChild(placeholder);
                }
            });

            item.addEventListener('dragend', () => {
                item.classList.remove('dragging');
                if (placeholder) {
                    placeholder.remove();
                    placeholder = null;
                }
                const targetList = item.closest('[data-sortable="board-column"]') || sourceList;
                if (!targetList) {
                    return;
                }
                sendOrder(targetList);
                if (sourceList && targetList !== sourceList) {
                    sendOrder(sourceList);
                }
            });
        });

        if (sortableListsBound.has(list)) {
            return;
        }
        list.addEventListener('dragover', (event) => {
            event.preventDefault();
            const dragging = document.querySelector('.task-list__item.dragging');
            if (!dragging) return;

            if (!placeholder) {
                placeholder = document.createElement('li');
                placeholder.className = 'task-list__placeholder';
                const { height } = dragging.getBoundingClientRect();
                placeholder.style.height = `${height}px`;
            }

            const afterElement = getDragAfterElement(list, event.clientY);
            if (afterElement == null) {
                list.appendChild(placeholder);
            } else {
                list.insertBefore(placeholder, afterElement);
            }
            list.insertBefore(dragging, placeholder);
        });
        sortableListsBound.add(list);
    });
}

function bindBacklogDragToBoards() {
    const backlogList = document.querySelector('[data-sortable="backlog"]');
    if (!backlogList) return;

    const moveUrlTemplate = backlogList.dataset.moveToBoardUrlTemplate;
    const reorderUrl = backlogList.dataset.reorderUrl;

    const sendBacklogOrder = () => {
        if (!reorderUrl) return;
        const order = Array.from(backlogList.querySelectorAll('[data-task-id]')).map((el) => Number(el.dataset.taskId));
        if (!order.length) {
            return;
        }
        fetch(reorderUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order }),
        }).catch((error) => console.error('Backlog reorder failed', error));
    };

    const buildMoveUrl = (taskId) => {
        if (moveUrlTemplate) {
            return moveUrlTemplate.replace(/0(?=\\/move-to-board)/, taskId);
        }
        return `/tasks/${taskId}/move-to-board`;
    };

    const boardTargets = document.querySelectorAll('[data-board-drop]');

    Array.from(backlogList.querySelectorAll('[data-task-id]')).forEach((item) => {
        if (backlogToBoardItemsBound.has(item)) {
            return;
        }
        backlogToBoardItemsBound.add(item);

        item.addEventListener('dragstart', (event) => {
            if (event.dataTransfer) {
                event.dataTransfer.setData('text/plain', item.dataset.taskId ?? '');
                event.dataTransfer.effectAllowed = 'move';
            }
            boardTargets.forEach((target) => target.classList.add('is-drop-enabled'));
        });

        item.addEventListener('dragend', () => {
            boardTargets.forEach((target) => target.classList.remove('is-drop-target', 'is-drop-enabled'));
        });
    });

    boardTargets.forEach((target) => {
        if (boardDropTargetsBound.has(target)) {
            return;
        }
        boardDropTargetsBound.add(target);

        target.addEventListener('dragover', (event) => {
            if (!event.dataTransfer) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            target.classList.add('is-drop-target');
        });

        target.addEventListener('dragleave', () => {
            target.classList.remove('is-drop-target');
        });

        target.addEventListener('drop', (event) => {
            event.preventDefault();
            target.classList.remove('is-drop-target');

            const taskId = Number(event.dataTransfer?.getData('text/plain') ?? 0);
            const boardId = Number(target.dataset.boardDrop ?? 0);

            if (!taskId || !boardId) {
                return;
            }

            fetch(buildMoveUrl(taskId), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ board_id: boardId }),
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error('Failed to move task to board');
                    }
                    return response.json();
                })
                .then(() => {
                    const taskEl = backlogList.querySelector(`[data-task-id="${taskId}"]`);
                    if (taskEl) {
                        taskEl.remove();
                        sendBacklogOrder();
                    }
                })
                .catch((error) => console.error(error));
        });
    });
}

function bindDraggableForm() {
    const form = document.querySelector('.floating-form');
    if (!form || floatingFormsBound.has(form)) return;
    floatingFormsBound.add(form);

    let isDragging = false;
    let startX = 0;
    let startY = 0;
    let initialLeft = 0;
    let initialTop = 0;

    const header = form.querySelector('.floating-form__header') || form;
    header.style.cursor = 'grab';

    const onMouseDown = (event) => {
        isDragging = true;
        form.style.transition = 'none';
        startX = event.clientX;
        startY = event.clientY;
        const rect = form.getBoundingClientRect();
        initialLeft = rect.left;
        initialTop = rect.top;
        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
    };

    const onMouseMove = (event) => {
        if (!isDragging) return;
        const dx = event.clientX - startX;
        const dy = event.clientY - startY;
        form.style.left = `${initialLeft + dx}px`;
        form.style.top = `${initialTop + dy}px`;
        form.style.right = 'auto';
        form.style.bottom = 'auto';
        form.style.position = 'fixed';
    };

    const onMouseUp = () => {
        isDragging = false;
        document.removeEventListener('mousemove', onMouseMove);
        document.removeEventListener('mouseup', onMouseUp);
    };

    header.addEventListener('mousedown', onMouseDown);
}

function bindInlineEditing() {
    document.querySelectorAll('[data-inline-edit]').forEach((element) => {
        if (inlineEditableElements.has(element)) {
            return;
        }
        inlineEditableElements.add(element);

        element.addEventListener('click', () => activateInlineEditor(element));
        element.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                activateInlineEditor(element);
            }
        });
    });
}

function activateInlineEditor(element) {
    if (element.dataset.editing === 'true') {
        return;
    }

    const field = element.dataset.inlineEdit;
    if (!field) {
        return;
    }

    element.dataset.editing = 'true';
    element.classList.add('is-inline-editing');

    const currentValue = element.dataset.inlineValue ?? '';
    const placeholder = element.dataset.inlineEmpty ?? '';
    const input = field === 'description' ? document.createElement('textarea') : document.createElement('input');

    if (field !== 'description') {
        input.type = 'text';
    } else {
        input.rows = Math.min(6, Math.max(3, currentValue.split('\n').length || 3));
    }

    input.className = 'inline-edit-input';
    input.value = currentValue;
    input.placeholder = placeholder;

    element.innerHTML = '';
    element.appendChild(input);

    const restorePrevious = () => {
        renderInlineDisplay(element, currentValue);
    };

    const onBlur = () => {
        submitInlineValue(element, field, input.value);
    };

    const onKeydown = (event) => {
        if (event.key === 'Enter' && (field !== 'description' || !event.shiftKey)) {
            event.preventDefault();
            input.blur();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            input.removeEventListener('blur', onBlur);
            restorePrevious();
        }
    };

    input.addEventListener('blur', onBlur, { once: true });
    input.addEventListener('keydown', onKeydown);

    requestAnimationFrame(() => {
        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);
    });
}

function submitInlineValue(element, field, rawValue) {
    const parentItem = element.closest('[data-inline-update],[data-task-update]');
    const updateUrl = parentItem?.dataset.inlineUpdate ?? parentItem?.dataset.taskUpdate;
    const previousValue = element.dataset.inlineValue ?? '';
    const normalizedValue = rawValue.trim();

    if (!updateUrl) {
        renderInlineDisplay(element, previousValue);
        return;
    }

    if (normalizedValue === previousValue) {
        renderInlineDisplay(element, previousValue);
        return;
    }

    element.classList.add('is-inline-loading');

    fetch(updateUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ [field]: normalizedValue }),
    })
        .then((response) => {
            if (!response.ok) {
                throw new Error('Failed to save task');
            }
            return response.json();
        })
        .then((payload) => {
            const entity = payload?.task ?? payload?.column;
            if (!payload || payload.status !== 'ok' || !entity) {
                throw new Error('Invalid server response');
            }
            updateInlineFields(parentItem, entity);
        })
        .catch((error) => {
            console.error(error);
            renderInlineDisplay(element, previousValue);
        })
        .finally(() => {
            element.classList.remove('is-inline-loading');
        });
}

function updateInlineFields(parentItem, entityData) {
    if (!parentItem || !entityData) {
        return;
    }

    Object.entries(entityData).forEach(([field, value]) => {
        const target = parentItem.querySelector(`[data-inline-edit="${field}"]`);
        if (!target) {
            return;
        }
        renderInlineDisplay(target, value ?? '');
    });
}

function renderInlineDisplay(element, value) {
    const placeholder = element.dataset.inlineEmpty ?? '';
    const normalizedValue = value ?? '';
    const isEmpty = normalizedValue.trim() === '';

    element.textContent = isEmpty ? placeholder : normalizedValue;
    element.dataset.inlineValue = normalizedValue;
    element.classList.toggle('is-inline-empty', isEmpty);
    element.classList.remove('is-inline-editing', 'is-inline-loading');
    delete element.dataset.editing;
}
