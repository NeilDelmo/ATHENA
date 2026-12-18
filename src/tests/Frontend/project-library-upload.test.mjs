import assert from 'node:assert/strict';
import test from 'node:test';
import { libraryFolderPath, readSelection } from '../../resources/js/project-library-upload.js';

function directory(name, batches) {
    return { isDirectory: true, name, createReader() {
        let index = 0;
        return { readEntries: resolve => resolve(batches[index++] || []) };
    } };
}

function entry(name) {
    return { isFile: true, name, file: resolve => resolve(new File(['content'], name)) };
}

test('directory drops read every browser batch and preserve empty folders and mixed selections', async () => {
    const first = Array.from({ length: 100 }, (_, i) => entry('first-' + i + '.pdf'));
    const second = Array.from({ length: 100 }, (_, i) => entry('second-' + i + '.docx'));
    const nested = directory('nested', [[entry('study.pdf'), directory('empty', [])]]);
    const selection = await readSelection([directory('Reports', [first, second, [nested]]), new File(['pdf'], 'standalone.pdf')]);
    assert.deepEqual(selection.folders, ['Reports', 'Reports/nested', 'Reports/nested/empty']);
    assert.equal(selection.files.length, 202);
    assert.equal(selection.files.at(-2).path, 'Reports/nested/study.pdf');
    assert.equal(selection.files.at(-1).path, 'standalone.pdf');
});

test('picker paths and directory handles preserve hierarchy', async () => {
    const file = new File(['content'], 'Budget.docx');
    Object.defineProperty(file, 'webkitRelativePath', { value: 'Projects/2026/Budget.docx' });
    const empty = { kind: 'directory', name: 'Empty', async *values() {} };
    const selection = await readSelection([file, empty]);
    assert.deepEqual(selection.folders, ['Empty']);
    assert.equal(selection.files[0].path, 'Projects/2026/Budget.docx');
    assert.deepEqual(libraryFolderPath([{ id: 1, parent_id: null }, { id: 2, parent_id: 1 }], 2).map(folder => folder.id), [1, 2]);
});
