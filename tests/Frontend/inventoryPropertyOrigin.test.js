import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    groupPropertiesByOrigin,
    isRequiredField,
    legacyFieldCheck,
    originOf,
    schemaOf,
    uniqueById,
    withOwnLegacyFields,
} from '../../resources/js/Pages/Inventory/Components/Article/propertyOrigin.js';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const assigned = (id, position = 0, isRequired = 0) => ({id, name: `P${id}`, pivot: {position, is_required: isRequired}});

const category = {id: 1, name: 'Bühne', properties: [assigned(2, 1), assigned(1, 0, 1), assigned(4, 2)]};
const subCategory = {id: 5, name: 'Hebezeuge', properties: [assigned(3, 0, '1'), assigned(4, 0)]};

test('Schema kennt Herkunft und Pflicht je Zuordnung, bei Doppelung gewinnt die Kategorie', () => {
    const schema = schemaOf(category, subCategory);

    assert.equal(schema.get(1).origin, 'category');
    assert.equal(schema.get(1).required, true);
    assert.equal(schema.get(3).origin, 'sub');
    assert.equal(schema.get(3).required, true);
    assert.equal(schema.get(4).origin, 'category');
    assert.equal(schema.has(9), false);
});

test('Schema verträgt fehlende Kategorie, Unterkategorie und nicht geladene Eigenschaften', () => {
    assert.equal(schemaOf(null, null).size, 0);
    assert.equal(schemaOf({id: 1, name: 'A'}, undefined).size, 0);
    assert.equal(originOf(1, null, null), 'legacy');
});

test('Gruppen: Kategorie, Unterkategorie, Altfelder; Reihenfolge der Zuordnung innerhalb der Gruppe', () => {
    const fields = [{id: 9, order: 2}, {id: 3}, {id: 4}, {id: 2}, {id: 8, order: 1}, {id: 1}];

    const groups = groupPropertiesByOrigin(fields, category, subCategory, (a, b) => a.order - b.order);

    assert.deepEqual(groups.map((group) => [group.key, group.name, group.items.map((item) => item.id)]), [
        ['category', 'Bühne', [1, 2, 4]],
        ['sub', 'Hebezeuge', [3]],
        ['legacy', '', [8, 9]],
    ]);
    assert.equal(groups[0].items[0], fields[5], 'dieselben Objekte, damit v-model greift');
});

test('Gruppen: leere Gruppen entfallen, ohne Kategorie ist alles Altfeld', () => {
    assert.deepEqual(groupPropertiesByOrigin([{id: 1}], category, null).map((group) => group.key), ['category']);
    assert.deepEqual(groupPropertiesByOrigin([{id: 1}, null], null, null).map((group) => group.key), ['legacy']);
    assert.deepEqual(groupPropertiesByOrigin([], category, subCategory), []);
    assert.deepEqual(groupPropertiesByOrigin(undefined, category, subCategory), []);
});

test('Eine Eigenschaft in Kategorie und Unterkategorie erscheint nur einmal', () => {
    const merged = uniqueById([...category.properties, ...subCategory.properties]);
    assert.deepEqual(merged.map((p) => p.id), [2, 1, 4, 3]);

    const groups = groupPropertiesByOrigin([{id: 4}, {id: 4}, {id: 3}], category, subCategory);
    assert.deepEqual(groups.map((group) => group.items.map((item) => item.id)), [[4], [3]]);

    assert.deepEqual(uniqueById(null), []);
    assert.deepEqual(uniqueById([null, {id: 1}, undefined]), [{id: 1}]);
});

test('Pflichtfeld: überall verpflichtend oder nur in dieser Zuordnung', () => {
    const schema = schemaOf(category, subCategory);

    assert.equal(isRequiredField(1, false, schema), true);
    assert.equal(isRequiredField(2, false, schema), false);
    assert.equal(isRequiredField(2, 1, schema), true);
    assert.equal(isRequiredField(9, false, schema), false, 'Altfeld ohne Zuordnung');
});

test('Artikelformular und Detailansicht entdoppeln die Felder aus Kategorie und Unterkategorie', () => {
    const form = read('resources/js/Pages/Inventory/Components/Article/Modals/AddEditArticleModal.vue');
    assert.match(form, /const categoryProps = uniqueById\(\[/);
    assert.match(form, /articleForm\.properties = uniqueById\(\[/);

    const detail = read('resources/js/Pages/Inventory/Components/Article/Modals/ArticleDetailModal.vue');
    assert.equal(detail.match(/const allCatProps = uniqueById\(\[/g)?.length, 2);
});

test('Altfelder überstehen den Neuaufbau der Felder, je Artikel bzw. Einzelstück die eigenen', () => {
    const field = (id, value = '', categoryProperty = true) => ({id, value, categoryProperty});
    const isLegacy = legacyFieldCheck(category, subCategory);

    assert.equal(isLegacy(field(9)), true);
    assert.equal(isLegacy(field(1)), false, 'kommt aus der Kategorie');
    assert.equal(isLegacy(field(3)), false, 'kommt aus der Unterkategorie');
    assert.equal(isLegacy(field(9, '', false)), false, 'fest eingebaute Eigenschaft');
    assert.equal(legacyFieldCheck(null, null)(field(1)), true, 'ohne Kategorie gehört kein Feld zu einem Schema');

    // Wechsel weg von der Unterkategorie: deren Feld (3) fällt weg, das Altfeld (9) bleibt mit seinem Wert
    const rebuilt = [field(1, 'a'), field(2, 'b'), field(4)];
    const pieceA = [field(1, 'a'), field(3, 'c'), field(9, 'alt')];
    const pieceB = [field(1, 'x'), field(8, 'nur hier')];

    assert.deepEqual(withOwnLegacyFields(rebuilt, pieceA, isLegacy).map((p) => [p.id, p.value]), [
        [1, 'a'], [2, 'b'], [4, ''], [9, 'alt'],
    ]);
    assert.deepEqual(withOwnLegacyFields(rebuilt, pieceB, isLegacy).map((p) => p.id), [1, 2, 4, 8]);
    assert.equal(withOwnLegacyFields(rebuilt, pieceA, null), rebuilt, 'ohne Prüfung bleibt es beim neuen Stand');
    assert.deepEqual(withOwnLegacyFields([field(9, 'neu')], pieceA, isLegacy).map((p) => p.value), ['neu'], 'nichts doppelt');
});

test('Artikelformular: Auswahl startet mit null, Watcher behalten Altfelder, neue Einzelstücke erben keine', () => {
    const form = read('resources/js/Pages/Inventory/Components/Article/Modals/AddEditArticleModal.vue');

    assert.match(form, /const selectedSubCategory = ref\(\(props\.article \? .* : null\) \?\? null\)/);
    assert.equal(form.match(/applyPropsToForm\(propsArr, isLegacy\)/g)?.length, 4);
    assert.equal(form.match(/applyPropsToForm\(propsArr\)/g), null);
    assert.equal(form.match(/const baseProps = templatePropsForNewPiece\(\)/g)?.length, 2);
});
