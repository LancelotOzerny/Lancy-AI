'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function element(tag)
{
    return {
        tagName: tag,
        children: [],
        append(...nodes)
        {
            this.children.push(...nodes);
        }
    };
}

const document = {
    createElement: element,
    createTextNode: text => ({textContent: text})
};
const source = fs.readFileSync(require('node:path').join(__dirname, '../script.js'), 'utf8');
const code = source.slice(source.indexOf('function appendLink('), source.indexOf('function highlight('));
const context = vm.createContext({document, URL, target: element('div')});

vm.runInContext(code + '\nappendInline(target, input);', Object.assign(context, {
    input: '1. https://example.com/doc?a=1&b=2.\n[Документация](https://example.com/api)\n' +
        '`https://example.com/code`\n[Опасная](javascript:alert(1))\n**https://example.com/bold**'
}));

const links = context.target.children.flatMap(node => node.tagName === 'strong' ? node.children : [node])
    .filter(node => node.tagName === 'a');
assert.equal(links.length, 3);
assert.equal(links[0].href, 'https://example.com/doc?a=1&b=2');
assert.equal(links[1].textContent, 'Документация');
for (const link of links)
{
    assert.equal(link.target, '_blank');
    assert.equal(link.rel, 'noopener noreferrer');
}
assert.equal(context.target.children.filter(node => node.tagName === 'code').length, 1);
console.log('Ссылки проверены.');
