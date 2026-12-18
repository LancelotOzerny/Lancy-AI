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
const storage=new Map();
let applyResult={applied:['lib/Test.php']};
const context=vm.createContext({
    $:id=>elements[id]??=element(),
    document:{createElement:tag=>element(tag)},
    fetch:async (url,options)=>
    {
        const payload=JSON.parse(options.body);
        requests.push(payload);
        return {
            ok:true,
            json:async ()=>payload.action==='apply'?applyResult:{files:['lib/Test.php']}
        };
    },
    API:'./api',
    KEY:'test',
    connected:true,
    controller:null,
    history:[],
    prompt:{value:''},
    localStorage:{
        setItem:(key,value)=>storage.set(key,value),
        getItem:key=>storage.get(key)??null,
        removeItem:key=>storage.delete(key)
    },
    addMessage:()=>{},
    save:()=>{},
    bottom:()=>{}
});

const source=fs.readFileSync(require('node:path').join(__dirname,'../workspaces.js'),'utf8');
vm.runInContext(source,context);
vm.runInContext(fs.readFileSync(require('node:path').join(__dirname,'../plans.js'),'utf8'),context);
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

    vm.runInContext(`
        acceptPlan({workspace:'test-project',goal:'Создать модуль',steps:[
            {title:'ORM',task:'Создать класс',files:['lib/Test.php']},
            {title:'Установка',task:'Создать установщик',files:['install/index.php']}
        ]});
    `,context);
    assert.equal(vm.runInContext('planStepRequest().step.files[0]',context),'lib/Test.php');
    assert.equal(vm.runInContext('workspacePlan.next',context),0);

    // Отклонение и частичная запись не завершают этап.
    const show=`
        showWorkspaceProposal({workspace:'test-project',operations:[
            {type:'write',path:'lib/Test.php',content:'test',expected:null}
        ]},0);
    `;
    vm.runInContext(show+'clearWorkspaceProposal();',context);
    assert.equal(vm.runInContext('workspacePlan.next',context),0);
    vm.runInContext(show,context);
    applyResult={applied:[],error:'Ошибка записи'};
    await vm.runInContext('applyWorkspaceProposal()',context);
    assert.equal(vm.runInContext('workspacePlan.next',context),0);

    // Обычное предложение не относится к плану.
    vm.runInContext(show.replace('},0)','})'),context);
    applyResult={applied:['lib/Test.php']};
    await vm.runInContext('applyWorkspaceProposal()',context);
    assert.equal(vm.runInContext('workspacePlan.next',context),0);
    vm.runInContext(show,context);
    await vm.runInContext('applyWorkspaceProposal()',context);
    assert.equal(vm.runInContext('workspacePlan.next',context),1);
    assert.equal(vm.runInContext('planStepRequest().step.files[0]',context),'install/index.php');
    vm.runInContext("selectedWorkspace='other-project'; restorePlan();",context);
    assert.equal(vm.runInContext('workspacePlan',context),null);
    vm.runInContext("selectedWorkspace='test-project'; restorePlan();",context);
    assert.equal(vm.runInContext('workspacePlan.next',context),1);
    vm.runInContext(`
        showWorkspaceProposal({workspace:'test-project',operations:[
            {type:'write',path:'install/index.php',content:'test',expected:null}
        ]},1);
    `,context);
    applyResult={applied:['install/index.php']};
    await vm.runInContext('applyWorkspaceProposal()',context);
    assert.equal(vm.runInContext('workspacePlan.next',context),2);
    assert.equal(elements.workspacePlanNext.hidden,true);
    console.log('Этапы, подтверждение и сохранение плана проверены.');
    vm.runInContext(`
        acceptPlan({
            workspace:'test-project',goal:'Создать lancy.settings',skill:'bitrix-module',
            blueprint:{id:'lancy.settings',date:'2026-12-18 00:00:00',entities:[
                {class:'GroupTable',fields:[{name:'NAME',type:'string',nullable:false}]}
            ]},
            steps:[{title:'Установщик',task:'Каркас',files:['lancy.settings/install/index.php']}]
        });
        restorePlan();
    `,context);
    assert.equal(vm.runInContext('planStepRequest().skill',context),'bitrix-module');
    assert.equal(vm.runInContext('planStepRequest().blueprint.id',context),'lancy.settings');
    assert.equal(elements.workspacePlanSchema.hidden,false);
    assert.match(elements.workspacePlanSchema.textContent,/GroupTable.*NAME/);
    console.log('Навык и схема модуля сохраняются вместе с планом.');
})().catch(error=>
{
    console.error(error);
    process.exitCode=1;
});
