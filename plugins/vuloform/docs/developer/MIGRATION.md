# Migration

`classes/Migration/`. The "import forms from another plugin" system behind the migration notice on
the Forms list. Reads another plugin's stored forms and turns each one into an ordinary VuloForm
form (the same `Forms\Schema::sanitize()` every hand-built form goes through); never writes to, or
otherwise touches, the source plugin's own data.

## Classes

| Class | Role |
| --- | --- |
| `MigratorInterface` | The contract: `get_id()`, `get_label()`, `list_available()`, `migrate()`. |
| `AbstractMigrator` | Implements `migrate()` and embed rewriting once; a concrete migrator only supplies what differs between source plugins. Keeps source-id → VuloForm-form-id in the `vuloform_migration_map` option (`MAP_OPTION`), so re-running a migration updates rather than duplicates a form. |
| `MigrationManager` | Registry (`MIGRATOR_CLASSES`); `list_sources()` for the migration screen's source list. |
| `EmbedReplacer` | After migrating, points the source plugin's embeds at the new forms site-wide - see [Embeds](#embeds). |
| `WpFormsMigrator`, `ForminatorMigrator`, `GravityFormsMigrator`, `ContactForm7Migrator`, `NinjaFormsMigrator`, `FormidableMigrator`, `FluentFormsMigrator` | One per source plugin. |

`Rest\Migration` exposes this at `GET /migration/sources` (detected plugins with a found-forms
count), `POST /migration/run` (`{ source, form_ids?, overwrite? }`) and
`POST /migration/deactivate-source` (`{ source }`), which updates the embeds again before switching
the source plugin off. Both POST routes answer with `posts_updated`/`references_updated`.

## `AbstractMigrator`

Every migrator used to duplicate the same ~60-line `migrate()` loop and shortcode-rewrite method;
`AbstractMigrator` now implements both once, and a concrete migrator supplies only:

```php
class MyPluginMigrator extends AbstractMigrator {
	public function get_id(): string { return 'my-plugin'; }
	public function get_label(): string { return __( 'My Plugin', 'vuloform' ); }
	public function list_available(): array { /* every source form, without writing anything */ }

	protected function is_active() { /* is the source plugin installed/active right now? */ }
	protected function shortcode_tags() { return array( 'my_plugin_form' ); } // more than one for an alias, e.g. Gravity Forms' `gravityform`/`gravityforms`
	protected function embed_blocks() { return array( 'my-plugin/form' => array( 'formId' ) ); } // optional: its block(s) and the attribute holding the form id
	protected function migrate_one( $source_id, ?int $existing_form_id, array &$errors ) {
		// Build one VuloForm schema from one source form, create or update it, return its id (0 on failure).
	}
}
```

`AbstractMigrator::migrate()` handles, identically for every migrator: skip-if-already-migrated
(unless `$overwrite`), recording the mapping, one error message per failed source form (built from
`get_label()`, not hand-typed per migrator), and rewriting embeds afterwards via
`update_embeds()`, which hands `EmbedReplacer` the map of every form ever migrated from this
source. A migrated form that `Schema::problems()` would refuse to publish (no field to fill in, a
choice field with no choices, ...) is saved as a draft, with the problems as a note.

## Embeds

Migrating a form is not enough if the pages still show the old one. `EmbedReplacer` rewrites, for
every migrated form:

| Where | What |
| --- | --- |
| `post_content` of every post type and status except revisions and trash (pages, posts, reusable blocks, block-theme templates) | Shortcodes from `shortcode_tags()` → `[vuloform id="M"]`; blocks from `embed_blocks()` → `<!-- wp:vuloform/form {"formId":M} /-->` (keeping `align` and `className`) |
| `widget_text`, `widget_custom_html`, `widget_block` options | The same |
| Elementor's `_elementor_data` post meta | Shortcodes inside any widget setting; `_elementor_element_cache` is deleted so Elementor renders afresh |

An embed whose form is not in the map is left exactly as it was, as is an escaped `[[tag]]`.
`shortcode_id_attrs()` (default `id`) lists the shortcode attributes that can name the form, and
`reference_aliases()` adds other values that name one: Contact Form 7's hash (its shortcode has used
`id="1a2b3c4"` since 5.8) and Formidable's form key. Post content is saved through
`wp_update_post()` with kses switched off for the call, so nothing but the embed changes.

Not rewritten: page-builder widgets that are the source plugin's own (Elementor's WPForms widget and
the like, which store the form id in their own settings), and builders that keep content outside
these places. Those forms are migrated; the page needs its form picked again.

It runs after every migration and again from the "Deactivate it" button, just before the source
plugin goes off, so embeds added after the migration are caught too. The forms to point at come from
the stored map, not the source plugin, so it works with the source plugin inactive (except
Formidable keys, which need Formidable's API); a VuloForm form deleted since is skipped. The admin
screen sends one source at a time, since two requests running at once could each save a page over the
other's change.

## Writing `migrate_one()`

The usual shape: read the source form, map its title/status, build `fields` by mapping each source
field through a `FIELD_TYPE_MAP` constant (source type slug → VuloForm type), and build `settings`
(confirmation, notifications) separately. A source field type with no VuloForm equivalent is
**reported as a compatibility note in `$errors`, never silently dropped or guessed at** - this is
the house rule across every migrator. Settings a migrator genuinely cannot translate safely
(Gravity Forms' and Fluent Forms' routing-based notification "send to", which can target a field's
own answer rather than a fixed address) are reported the same way instead of being guessed at.

### Placeholders in notifications

Every source plugin has its own placeholder syntax (`[your-email]`, `{field_id="3"}`,
`{field:email}`, `{inputs.email}`, `[25]`, `{email-1}`), and VuloForm's `Formatter::fill()` only
understands `{field_key}`, `{all_fields}`, `{form_title}`, `{site_name}`, `{site_url}` and `{admin_email}` - anything
else becomes empty, and a `to` that ends up empty skips the email. So a migrator converts them:

- give each field a `source_ref` (the name or names the source's placeholders use for it), then call
  `self::assign_keys( $fields )`, which sets each field's `key` with `Schema::claim_key()` (the
  rule the saved form uses) and returns `source_ref => '{key}'`;
- add the source's own site/form tags to that map and build a converter with
  `self::converter( $regex, $known, $unknown )`; run `to`, `subject`, `message`, the reply-to and
  the confirmation message through it. A placeholder it does not know is left as written and
  collected; `self::report_placeholders()` turns those into one note per form;
- build each email with `self::email_notification()`: an empty `to` becomes `{admin_email}`, and
  the reply-to is kept only when it converted to exactly one field's placeholder.

A notification whose recipient is chosen from the answers (routing) is reported with
`self::report_routed()` and not migrated.
Gravity Forms' notifications are still only reported: its source could not be checked.

`VuloForm()->forms->update()`/`create()` are called directly; the returned schema still goes
through `Schema::sanitize()` inside `FormRepository`, so a migrator never has to fully trust its
own output.

## Source verifiability

WPForms, Forminator, Contact Form 7, Ninja Forms, Formidable and Fluent Forms are hosted on
wp.org/SVN, so their migrators are built against (and where practical verified against) that public
source. **Gravity Forms is not** - it has no free tier and isn't on wp.org - so
`GravityFormsMigrator` is built against `GFAPI`'s own long-documented, stable public object shape
instead, and says so in its own class doc comment. The field, action and notification shapes of
WPForms, Forminator, Contact Form 7, Ninja Forms, Formidable and Fluent Forms were last checked by
migrating real forms on a test site (December 2026: WPForms Lite 2.0.6, Forminator 1.59.1, Contact
Form 7 6.2.7, Ninja Forms 3.16.4, Formidable 7.3, Fluent Forms 7.0.1). Treat any future migrator the
same way: state plainly in the class doc comment whether field mappings were confirmed against
source, or are built from docs only, so the next person touching it knows how much to trust an
assumption before changing it.

## Adding a migrator

1. Create `classes/Migration/{Plugin}Migrator.php` extending `AbstractMigrator`.
2. Add it to `MigrationManager::MIGRATOR_CLASSES`.
3. Write `tests/php/src/test-migration.php` coverage: known field types map correctly, an unsupported
   type is reported not dropped, and (if the source plugin uses one) a bootstrap stub for whatever
   global class/function its own SDK exposes - see `tests/php/bootstrap.php`'s `GFAPI` stub for the
   pattern when a plugin's own API can't be reached through `Functions\when()` (static methods, not
   plain functions).
