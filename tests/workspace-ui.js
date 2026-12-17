'use strict';

const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');

function element(tag='div')
{
    return {
        tagName:tag.toUpperCase(),
        children:[],
        append(...nodes)
        {
            this.children.push(...nodes);
        },
        replaceChildren(...nodes)
        {
            this.children=nodes;
        }
    };
}

const elements={};
const requests=[];
const context=vm.createContext({
    $:id=>elements[id]??=element(),
    document:{createElement:tag=>element(tag)},
    fetch:async (url,options)=>
    {
        const payload=JSON.parse(options.body);
        requests.push(payload);
        return {
            ok:true,
            json:async ()=>payload.action==='apply'?{applied:['lib/Test.php']}:{files:['lib/Test.php']}
        };
    },
    API:'./api',
    KEY:'test',
    connected:true,
    controller:null,
    history:[],
    addMessage:()=>{},
    save:()=>{},
    bottom:()=>{}
});

const source=fs.readFileSync(require('node:path').join(__dirname,'../workspaces.js'),'utf8');
vm.runInContext(source,context);
vm.runInContext("selectedWorkspace='test-project';",context);
vm.runInContext(`
showWorkspaceProposal({
    workspace:'test-project',
    operations:[{type:'write',path:'lib/Test.php',content:'<script>test</script>',expected:null}]
});
`,context);

assert.equal(requests.length,0);
assert.equal(elements.workspaceProposal.hidden,false);
assert.equal(elements.workspaceProposalFiles.children[0].children[1].textContent,'<script>test</script>');
assert.equal(elements.send.disabled,true);
vm.runInContext('clearWorkspaceProposal();',context);
assert.equal(requests.length,0);
assert.equal(elements.workspaceProposal.hidden,true);
vm.runInContext(`
showWorkspaceProposal({
    workspace:'test-project',
    operations:[{type:'write',path:'lib/Test.php',content:'test',expected:null}]
});
`,context);

(async ()=>
{
    await vm.runInContext('applyWorkspaceProposal()',context);
    assert.equal(requests[0].action,'apply');
    assert.equal(requests[0].confirmed,true);
    assert.equal(requests[0].workspace,'test-project');
    assert.equal(elements.workspaceProposal.hidden,true);
    console.log('Подтверждение изменений проверено.');
})().catch(error=>
{
    console.error(error);
    process.exitCode=1;
});
