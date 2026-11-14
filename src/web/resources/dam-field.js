/**
 * b10k DAM field.
 *
 * A connector registers its picker once:
 *
 *   B10kDam.registerProvider('bynder', {
 *     // Open the DAM's picker. Call done(items) with what the editor picked,
 *     // where each item is { payload: <raw picker object>, preview: {...} }.
 *     open(config, field, done) { ... },
 *   });
 *
 * `preview` is { id, name, type, thumbnailUrl, width, height, limitedUse }.
 * The raw payload is what gets saved; the server turns it into an asset.
 */
(function (window) {
  'use strict';

  if (window.B10kDam) {
    return;
  }

  const providers = {};

  function previewOf(item) {
    // A saved asset carries its own preview data.
    if (item && item.provider) {
      return {
        id: String(item.id),
        name: item.name || String(item.id),
        type: item.type || 'image',
        thumbnailUrl: item.thumbnailUrl || (item.type === 'image' || !item.type ? item.url : null),
        width: item.width || null,
        height: item.height || null,
        extension: item.extension || null,
        limitedUse: !!item.limitedUse,
      };
    }
    return item && item.__preview ? item.__preview : { id: '', name: '?', type: 'document' };
  }

  function el(tag, attrs, children) {
    const node = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([key, value]) => {
      if (value === null || value === undefined || value === false) return;
      if (key === 'text') node.textContent = value;
      else node.setAttribute(key, value === true ? '' : value);
    });
    (children || []).forEach((child) => child && node.appendChild(child));
    return node;
  }

  class Field {
    constructor(container) {
      this.container = container;
      this.config = JSON.parse(container.dataset.config || '{}');
      this.input = container.querySelector('[data-dam-value]');
      this.list = container.querySelector('[data-dam-list]');
      this.button = container.querySelector('[data-dam-select]');

      let saved = [];
      try {
        saved = JSON.parse((this.input && this.input.value) || '[]') || [];
      } catch (e) {
        saved = [];
      }
      this.items = Array.isArray(saved) ? saved : [];

      if (this.button) {
        this.button.addEventListener('click', () => this.open());
      }
      this.render();
    }

    get max() {
      return this.config.maxAssets || null;
    }

    open() {
      const provider = providers[this.config.provider];
      if (!provider) {
        Craft.cp.displayError(`The ${this.config.providerName || this.config.provider} picker isn’t loaded.`);
        return;
      }
      provider.open(this.config, this, (picked) => this.add(picked || []));
    }

    /** Ids already in the field, for the picker to preselect. */
    selectedIds() {
      return this.items.map((item) => previewOf(item).id).filter(Boolean);
    }

    add(picked) {
      const single = this.max === 1;
      const items = single ? [] : this.items.slice();
      const seen = new Set(items.map((item) => previewOf(item).id));

      picked.forEach(({ payload, preview }) => {
        if (!payload || !preview || !preview.id || seen.has(String(preview.id))) return;
        if (this.config.allowedTypes && !this.config.allowedTypes.includes(preview.type)) return;
        seen.add(String(preview.id));
        // The preview rides along in memory only; it's stripped before saving.
        items.push(Object.assign({}, payload, { __preview: preview }));
      });

      this.items = this.max ? items.slice(-this.max) : items;
      this.changed();
    }

    remove(index) {
      this.items.splice(index, 1);
      this.changed();
    }

    move(index, delta) {
      const target = index + delta;
      if (target < 0 || target >= this.items.length) return;
      const [item] = this.items.splice(index, 1);
      this.items.splice(target, 0, item);
      this.changed();
    }

    changed() {
      if (this.input) {
        const clean = this.items.map((item) => {
          const copy = Object.assign({}, item);
          delete copy.__preview;
          return copy;
        });
        this.input.value = JSON.stringify(clean);
        // Let Craft's element editor notice the change (drafts, autosave).
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        if (window.jQuery) window.jQuery(this.input).trigger('change');
      }
      this.render();
    }

    render() {
      const labels = this.config.labels || {};
      this.list.innerHTML = '';

      this.items.forEach((item, index) => {
        const p = previewOf(item);
        const thumb = p.thumbnailUrl
          ? el('img', { src: p.thumbnailUrl, alt: '', loading: 'lazy' })
          : el('span', { class: 'b10k-dam-type', text: p.extension || p.type });

        const meta = el('span', { class: 'b10k-dam-meta' }, [
          el('span', { class: 'b10k-dam-name', text: p.name, title: p.name }),
          p.width && p.height ? el('span', { class: 'b10k-dam-size light', text: `${p.width} × ${p.height}` }) : null,
          p.limitedUse ? el('span', { class: 'b10k-dam-flag', text: labels.limitedUse || 'Limited use' }) : null,
        ]);

        const actions = this.input ? el('span', { class: 'b10k-dam-actions' }, [
          this.items.length > 1 ? this.actionButton('↑', labels.moveUp, () => this.move(index, -1), index === 0) : null,
          this.items.length > 1 ? this.actionButton('↓', labels.moveDown, () => this.move(index, 1), index === this.items.length - 1) : null,
          this.actionButton('×', labels.remove, () => this.remove(index)),
        ]) : null;

        this.list.appendChild(el('li', { class: 'b10k-dam-item' }, [
          el('span', { class: 'b10k-dam-thumb' }, [thumb]),
          meta,
          actions,
        ]));
      });

      if (this.button) {
        const full = this.max && this.max > 1 && this.items.length >= this.max;
        this.button.disabled = !!full;
        this.button.classList.toggle('disabled', !!full);
      }
    }

    actionButton(symbol, label, handler, disabled) {
      const button = el('button', { type: 'button', class: 'btn small', title: label, 'aria-label': label, disabled: !!disabled, text: symbol });
      button.addEventListener('click', handler);
      return button;
    }
  }

  /** Load an external script once; resolves when it has run. */
  const scripts = {};
  function loadScript(src) {
    if (!scripts[src]) {
      scripts[src] = new Promise((resolve, reject) => {
        const tag = document.createElement('script');
        tag.src = src;
        tag.async = true;
        tag.onload = resolve;
        tag.onerror = () => {
          delete scripts[src];
          reject(new Error(`Could not load ${src}`));
        };
        document.head.appendChild(tag);
      });
    }
    return scripts[src];
  }

  window.B10kDam = {
    registerProvider(handle, provider) {
      providers[handle] = provider;
    },
    initField(container) {
      if (!container || container.b10kDamField) return container && container.b10kDamField;
      container.b10kDamField = new Field(container);
      return container.b10kDamField;
    },
    loadScript,
  };
})(window);
