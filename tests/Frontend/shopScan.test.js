import test from 'node:test'
import assert from 'node:assert/strict'
import { SAME_CODE_PAUSE_MS, shouldIgnoreScan } from '../../resources/js/Pages/Shop/Composables/shopScan.js'

test('the same code is not read again while it is still in front of the camera', () => {
    const last = { value: 'A-1', at: 10000 }

    assert.equal(shouldIgnoreScan(last, 'A-1', 10000 + SAME_CODE_PAUSE_MS - 1), true)
    assert.equal(shouldIgnoreScan(last, 'A-1', 10000 + SAME_CODE_PAUSE_MS), false)
    assert.equal(shouldIgnoreScan(last, 'B-2', 10001), false)
    assert.equal(shouldIgnoreScan({ value: '', at: 0 }, 'A-1', 5), false)
})
