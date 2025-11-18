import './bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';
import './styles/layout.css';

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');

document.addEventListener('DOMContentLoaded', () => {
    bindToggles();
    bindDraggableBacklog();
    bindDraggableForm();
});

function bindToggles() {
    document.querySelectorAll('[data-toggle]').forEach((toggleButton) => {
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
}

function bindDraggableForm() {
    const form = document.querySelector('.floating-form');
    if (!form) return;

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
