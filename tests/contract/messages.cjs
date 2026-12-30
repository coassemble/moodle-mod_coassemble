// Exercise the source AMD module without a browser or a live Moodle session.
const assert = require('assert').strict;
const fs = require('fs');
const vm = require('vm');
const fixtures = require('./fixtures.json');
const schema = require('./schema.json');

// Compile only the draft-07 shapes used here. Visit every branch even if no fixture selects it.
function compile(rule) {
    if (typeof rule === 'object' && !Array.isArray(rule) && Object.keys(rule).length === 0) {
        return () => true;
    }
    const keys = {
        object: ['type', 'properties', 'required', 'additionalProperties'],
        array: ['type', 'items'],
        string: ['type', 'pattern', 'minLength', 'const'],
        number: ['type', 'const'],
        boolean: ['type', 'const'],
        null: ['type'],
    };
    const allowed = rule.anyOf ? ['anyOf'] : keys[rule.type];
    assert(allowed && Object.keys(rule).every(key => allowed.includes(key)), JSON.stringify(rule));
    if (rule.anyOf) {
        const choices = rule.anyOf.map(compile);
        return value => choices.some(matches => matches(value));
    }
    if (rule.type === 'object') {
        assert.equal(rule.additionalProperties, false);
        const fields = new Map(Object.entries(rule.properties).map(([key, field]) => [key, compile(field)]));
        return value => value !== null && typeof value === 'object' && !Array.isArray(value) &&
            (rule.required || []).every(key => Object.prototype.hasOwnProperty.call(value, key)) &&
            Object.keys(value).every(key => fields.has(key) && fields.get(key)(value[key]));
    }
    if (rule.type === 'array') {
        const matches = compile(rule.items);
        return value => Array.isArray(value) && value.every(matches);
    }
    const pattern = rule.pattern && new RegExp(rule.pattern, 'u');
    return value => (rule.type === 'null' ? value === null : typeof value === rule.type) &&
        (!('const' in rule) || value === rule.const) && (!pattern || pattern.test(value)) &&
        (!rule.minLength || [...value].length >= rule.minLength);
}

assert.equal(schema.version, 1);
for (const name of ['hostEvent', 'embedCourse', 'learner', 'authorizeRedirect', 'tokenError']) {
    const matches = compile(schema.definitions[name]);
    for (const group of ['valid', 'invalid']) {
        assert(fixtures[name][group].length);
        fixtures[name][group].forEach(value => assert.equal(matches(value), group === 'valid', name + JSON.stringify(value)));
    }
}

const origin = 'https://embed.example';
const source = {};
const events = fixtures.hostEvent.valid;
const script = fs.readFileSync(__dirname + '/../../amd/src/embed.js', 'utf8');

function host(mode) {
    const calls = [];
    const frame = {contentWindow: source, closest: () => null};
    const status = {hidden: true};
    const window = {location: {}, addEventListener: (name, listener) => window[name] = listener};
    const document = {
        getElementById: id => ({frame, status})[id],
        addEventListener() {},
        fonts: {ready: new Promise(() => {})},
    };
    const ajax = {call(requests) {
        calls.push(...JSON.parse(JSON.stringify(requests)));
        return [Promise.resolve()];
    }};
    const strings = {get_strings: async() => ['Error', 'Expired']};
    const define = (deps, factory) => factory(ajax, {}, strings).init({
        mode, cmid: 7, iframeId: 'frame', statusElId: 'status', expectedOrigin: origin,
        syncProgress: true, persistCourse: true, backUrl: '/course',
    });
    vm.runInNewContext(script, {define, window, document, ResizeObserver: class {observe() {}}});
    return {calls, status, window};
}

async function checkMessages() {
    const viewer = host('view');
    const progress = events.find(item => item.type === 'course' && item.event === 'progress');
    for (const data of ['{', JSON.stringify(JSON.stringify(progress))]) {
        viewer.window.message({origin, source, data});
    }
    assert.deepEqual(viewer.calls, []);
    const editor = host('edit');
    for (const event of ['start', 'commenced', 'progress', 'complete', 'created', 'updated', 'generated']) {
        const examples = events.filter(item => item.type === 'course' && item.event === event);
        assert(examples.length, event);
        const editing = ['created', 'updated', 'generated'].includes(event);
        for (const example of examples) {
            for (const data of [example, JSON.stringify(example)]) {
                const target = editing ? editor : viewer;
                target.window.message({origin: 'https://other.example', source, data});
                target.window.message({origin, source: {}, data});
                assert.deepEqual(target.calls, []);
                target.window.message({origin, source, data});
                assert.deepEqual(target.calls.splice(0), [editing ? {
                    methodname: 'mod_coassemble_update_course',
                    args: {cmid: 7, courseid: example.data.id, title: example.data.title},
                } : {methodname: 'mod_coassemble_update_progress', args: {cmid: 7}}]);
            }
        }
    }
    for (const [status, message] of [['expired', 'Expired'], ['error', 'Error']]) {
        const data = events.find(item => item.type === 'session' && item.status === status);
        viewer.window.message({origin, source, data: JSON.stringify(data)});
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(viewer.status.hidden, false);
        assert.equal(viewer.status.textContent, message);
    }
    viewer.window.message({origin, source, data: events.find(item => item.type === 'back')});
    assert.equal(viewer.window.location.href, '/course');
}

checkMessages().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
