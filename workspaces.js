'use strict';

let selectedWorkspace='';
let workspaceProposal=null;
let workspaceWorking=false;
let workspaceGeneration=false;
let treeVersion=0;

function workspaceHistoryKey()
{
    return selectedWorkspace ? KEY+':workspace:'+selectedWorkspace : KEY;
}

function workspaceBlocked()
{
    return workspaceWorking||!!workspaceProposal;
}

function lockWorkspace(active)
{
    workspaceGeneration=active;
    const busy=active||workspaceWorking;
    $('workspaceSelect').disabled=busy||!!workspaceProposal;
    $('workspaceCreate').disabled=busy||!!workspaceProposal;
    $('workspaceRefresh').disabled=busy;
    $('workspaceApply').disabled=busy;
    $('workspaceReject').disabled=busy;
    $('clear').disabled=busy||!!workspaceProposal;
    $('send').disabled=!connected||busy||!!workspaceProposal||!!controller;
    lockPlan(busy);
}

function workspaceStatus(message)
{
    $('workspaceStatus').textContent=message;
    $('workspaceStatus').hidden=!message;
}

async function workspaceRequest(action, data={})
{
    const response=await fetch(API+'/workspaces.php',{
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({action,...data})
    });
    const result=await response.json();
    if(!response.ok||result.error&&!Array.isArray(result.applied))throw Error(result.error||'Ошибка запроса');
    return result;
}

function fillWorkspaceSelect(projects)
{
    const select=$('workspaceSelect');
    select.replaceChildren(new Option('Обычный чат',''),...projects.map(name=>new Option(name,name)));
    select.value=selectedWorkspace;
}

function switchWorkspace(name)
{
    if(workspaceGeneration||workspaceBlocked())return;
    save();
    selectedWorkspace=name;
    history=[];
    try
    {
        const saved=JSON.parse(localStorage.getItem(workspaceHistoryKey())||'{}');
        if(Array.isArray(saved.messages))
        {
            history=saved.messages.filter(item=>['user','assistant'].includes(item.role)&&typeof item.content==='string');
        }
    }
    catch
    {
    }
    messages.querySelectorAll('.chat-message').forEach(element=>element.remove());
    $('empty').hidden=!!history.length;
    history.forEach(addMessage);
    prompt.value='';
    resize();
    $('workspaceFiles').hidden=!name;
    $('workspaceFiles').open=!!name;
    $('workspaceRefresh').hidden=!name;
    $('workspacePreview').hidden=true;
    $('workspaceTree').replaceChildren();
    workspaceStatus('');
    restorePlan();
    lockWorkspace(false);
    treeVersion++;
    if(name)refreshWorkspaceTree();
    bottom(true);
}

async function refreshWorkspaceTree()
{
    if(!selectedWorkspace)return;
    const version=++treeVersion;
    const name=selectedWorkspace;
    try
    {
        const data=await workspaceRequest('tree',{workspace:name});
        if(version!==treeVersion||name!==selectedWorkspace)return;
        const tree=$('workspaceTree');
        tree.replaceChildren();
        if(!data.files.length)tree.textContent='Пока нет файлов.';
        for(const path of data.files)
        {
            const item=document.createElement(path.endsWith('/')?'div':'button');
            item.className='workspace-panel__item';
            item.textContent=path;
            if(item.tagName==='BUTTON')
            {
                item.type='button';
                item.onclick=()=>previewWorkspaceFile(name,path,version);
            }
            tree.append(item);
        }
    }
    catch(error)
    {
        if(version===treeVersion)workspaceStatus(error.message);
    }
}

async function previewWorkspaceFile(name,path,version)
{
    try
    {
        const file=await workspaceRequest('read',{workspace:name,path});
        if(version!==treeVersion||name!==selectedWorkspace)return;
        const preview=$('workspacePreview');
        preview.textContent=path+'\n\n'+file.content;
        preview.hidden=false;
    }
    catch(error)
    {
        if(version===treeVersion)workspaceStatus(error.message);
    }
}

function showWorkspaceProposal(proposal, step=null)
{
    if(proposal.workspace!==selectedWorkspace||!Array.isArray(proposal.operations)||!proposal.operations.length)return;
    workspaceProposal=proposal;
    workspaceProposalStep=step;
    $('workspaceProposalCount').textContent=proposal.operations.length+' операций';
    const list=$('workspaceProposalFiles');
    list.replaceChildren();
    for(const operation of proposal.operations)
    {
        const details=document.createElement('details');
        const summary=document.createElement('summary');
        const type=operation.type==='mkdir'?'Каталог':operation.expected===null?'Новый файл':'Изменение';
        summary.textContent=type+': '+operation.path;
        details.append(summary);
        if(operation.type==='write')
        {
            const code=document.createElement('pre');
            code.textContent=operation.content;
            details.append(code);
        }
        list.append(details);
    }
    $('workspaceProposal').hidden=false;
    lockWorkspace(false);
}

function clearWorkspaceProposal()
{
    workspaceProposal=null;
    workspaceProposalStep=null;
    $('workspaceProposal').hidden=true;
    $('workspaceProposalFiles').replaceChildren();
    lockWorkspace(workspaceGeneration);
}

async function applyWorkspaceProposal()
{
    if(!workspaceProposal||workspaceWorking||workspaceGeneration)return;
    workspaceWorking=true;
    lockWorkspace(false);
    try
    {
        const result=await workspaceRequest('apply',{...workspaceProposal,confirmed:true});
        const applied=result.applied||[];
        const message={
            role:'assistant',
            content:(applied.length?'Записано: '+applied.join(', '):'Файлы не записаны.')+
                (result.error?'\nОшибка: '+result.error:'')
        };
        history.push(message);
        addMessage(message);
        save();
        workspaceStatus(result.error||'Изменения записаны.');
        completePlanStep(workspaceProposalStep,result,workspaceProposal.operations);
        clearWorkspaceProposal();
        $('workspacePreview').hidden=true;
        await refreshWorkspaceTree();
        bottom(true);
    }
    catch(error)
    {
        workspaceStatus(error.message+' Проверь дерево файлов перед повторной записью.');
    }
    finally
    {
        workspaceWorking=false;
        lockWorkspace(false);
    }
}

async function initWorkspaces()
{
    initPlans();
    const select=$('workspaceSelect');
    select.onchange=()=>switchWorkspace(select.value);
    $('workspaceRefresh').onclick=refreshWorkspaceTree;
    $('workspaceReject').onclick=()=>
    {
        clearWorkspaceProposal();
        workspaceStatus('Изменения отклонены.');
    };
    $('workspaceApply').onclick=applyWorkspaceProposal;
    $('workspaceCreate').onclick=async ()=>
    {
        if(workspaceGeneration||workspaceBlocked())return;
        const name=window.prompt('Имя проекта, например lancy.settings');
        if(!name||!name.trim())return;
        workspaceWorking=true;
        lockWorkspace(false);
        try
        {
            const result=await workspaceRequest('create',{workspace:name.trim()});
            fillWorkspaceSelect(result.projects);
            workspaceWorking=false;
            switchWorkspace(name.trim());
            select.value=selectedWorkspace;
        }
        catch(error)
        {
            workspaceStatus(error.message);
        }
        finally
        {
            workspaceWorking=false;
            lockWorkspace(workspaceGeneration);
        }
    };
    try
    {
        const result=await workspaceRequest('list');
        fillWorkspaceSelect(result.projects);
    }
    catch(error)
    {
        workspaceStatus(error.message);
    }
}
