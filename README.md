# b10k DAM core for Craft CMS

The shared core of b10k's DAM connectors for Craft CMS. You don't install it
yourself: a connector such as
[Bynder Assets](https://github.com/b10k-nl/craft-bynder-assets) requires it,
and Composer brings it along.

It holds what every connector needs, so each one stays small:

- `Asset` and `AssetCollection` — a picked file and a field's value, with
  `url`, `getUrl()`, `transform()`, `srcset()` and `img()` for templates.
- `Transform` — a provider-neutral transform, using Craft's vocabulary
  (`width`, `height`, `mode: crop|fit|stretch`, `position`, `format`, `quality`).
- `fields\DamField` — the base field: storage, validation, the control-panel
  list (thumbnails, reorder, remove), search keywords and previews.
- `ProviderInterface` — what a connector implements: turn its picker's
  payload into an `Asset`, and build its CDN's transform URLs.

## Writing a connector

1. Implement `ProviderInterface` (`normalize()`, `supportsTransforms()`,
   `transformUrl()`).
2. Extend `DamField`: return the provider from `getProvider()` and register
   the picker JS in `registerPickerAssets()`.
3. In the plugin's `init()`:

   ```php
   \b10k\dam\Dam::bootstrap();
   \b10k\dam\ProviderRegistry::register($this->getProvider());
   ```

4. In the picker JS, register the provider with the field UI:

   ```js
   B10kDam.registerProvider('acme', {
     open(config, field, done) {
       // Open the DAM's picker, then:
       done(picked.map((item) => ({ payload: item, preview: { id, name, type, thumbnailUrl } })));
     },
   });
   ```

The raw `payload` is posted with the entry and turned into an `Asset` on the
server by `normalize()`, so the picker's format is handled in one place.

## License

MIT
