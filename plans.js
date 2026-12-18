'use strict';

let workspacePlan=null;
let workspaceProposalStep=null;

function planKey()
{
    return KEY+':plan:'+selectedWorkspace;
}

function selectedSkill()
{
    return selectedWorkspace?$('workspaceSkill').value||'general':'general';
}

function validPlan(plan)
{
    return plan&&typeof plan.goal==='string'&&plan.goal.trim()&&plan.goal.length<=1600
        &&Array.isArray(plan.steps)&&plan.steps.length>0&&plan.steps.length<=12
        &&Number.isInteger(plan.next)&&plan.next>=0&&plan.next<=plan.steps.length
        &&(plan.skill!=='bitrix-module'||(plan.blueprint&&Array.isArray(plan.blueprint.entities)
            &&plan.blueprint.entities.every(entity=>entity&&typeof entity.class==='string'
                &&Array.isArray(entity.fields))))
        &&plan.steps.every(step=>step&&typeof step.title==='string'&&typeof step.task==='string'
            &&Array.isArray(step.files)&&step.files.length>0&&step.files.length<=2
            &&step.files.every(path=>typeof path==='string'&&path.length>0));
}

function savePlan()
{
    try
    {
        if(workspacePlan)localStorage.setItem(planKey(),JSON.stringify(workspacePlan));
        else localStorage.removeItem(planKey());
    }
    catch
    {
        workspaceStatus('Не удалось сохранить план в браузере.');
    }
}

function restorePlan()
{
    workspacePlan=null;
    $('workspaceSkill').value='general';
    if(selectedWorkspace)
    {
        try
        {
            const plan=JSON.parse(localStorage.getItem(planKey())||'null');
            if(validPlan(plan))workspacePlan=plan;
            const skill=localStorage.getItem(planKey()+':skill');
            $('workspaceSkill').value=skill||workspacePlan?.skill||'general';
        }
        catch
        {
        }
    }
    $('workspacePlan').open=false;
    renderPlan();
}

function lockPlan(busy)
{
    const disabled=busy||!!workspaceProposal||!!controller;
    $('workspacePlanCreate').hidden=!selectedWorkspace;
    $('workspaceSkillLabel').hidden=!selectedWorkspace;
    $('workspaceSkill').disabled=disabled;
    $('workspacePlanCreate').disabled=disabled||!connected;
    $('workspacePlanNext').disabled=disabled||!connected;
    $('workspacePlanClear').disabled=disabled;
}

function renderPlan()
{
    const plan=workspacePlan;
    $('workspacePlan').hidden=!plan||!selectedWorkspace;
    const list=$('workspacePlanSteps');
    list.replaceChildren();
    if(!plan)return;
    $('workspacePlanSummary').textContent=(plan.blueprint?'Каркас модуля':'План разработки')
        +' · '+plan.next+'/'+plan.steps.length;
    $('workspacePlanGoal').textContent=plan.goal;
    const schema=$('workspacePlanSchema');
    schema.hidden=!plan.blueprint;
    schema.textContent=plan.blueprint?plan.blueprint.entities.map(entity=>
        entity.class+': ID, '+entity.fields.map(field=>
            field.name+' ('+field.type+(field.nullable?', NULL':'')+')').join(', ')
    ).join('\n'):'';
    $('workspacePlanNext').hidden=plan.next===plan.steps.length;
    $('workspacePlanNext').textContent=plan.next===0?'Начать первый этап':'Выполнить следующий этап';
    plan.steps.forEach((step,index)=>
    {
        const item=document.createElement('li');
        const title=document.createElement('strong');
        const task=document.createElement('div');
        const files=document.createElement('div');
        item.className='workspace-plan__step'+(index===plan.next?' workspace-plan__step--current':'');
        const status=index<plan.next?'Записано':index===plan.next?'Текущий':'Ожидает';
        title.textContent=status+' — '+step.title;
        task.textContent=step.task;
        files.className='workspace-plan__paths';
        files.textContent=step.files.join(', ');
        item.append(title,task,files);
        list.append(item);
    });
}

function acceptPlan(plan)
{
    if(plan.workspace!==selectedWorkspace)return;
    const candidate={
        goal:plan.goal,steps:plan.steps,next:0,skill:plan.skill||'general',blueprint:plan.blueprint||null
    };
    if(!validPlan(candidate))
    {
        workspaceStatus('Модель вернула некорректный план.');
        return;
    }
    workspacePlan=candidate;
    savePlan();
    renderPlan();
    $('workspacePlan').open=true;
}

function planStepRequest()
{
    if(!workspacePlan||workspacePlan.next>=workspacePlan.steps.length)return null;
    const plan=workspacePlan;
    const index=plan.next;
    const step=plan.steps[index];
    const structure=plan.steps.map(item=>item.files.join(', ')).join('; ').slice(0,600);
    const extra=prompt.value.trim();
    if(plan.blueprint&&extra)
    {
        workspaceStatus('Каркас использует согласованную схему. Уточнения отправь обычным сообщением или пересоздай план.');
        return null;
    }
    if(extra.length>400)
    {
        workspaceStatus('Уточнение к этапу должно быть не длиннее 400 символов.');
        return null;
    }
    return {
        mode:'step',
        step,
        index,
        skill:plan.skill||'general',
        blueprint:plan.blueprint,
        text:'Этап '+(index+1)+'/'+plan.steps.length+': '+step.title+'\n'+step.task
            +(extra?'\nУточнение: '+extra:''),
        requestText:'Цель проекта: '+plan.goal+'\nЭтап '+(index+1)+'/'+plan.steps.length
            +'\nФайлы всего плана: '+structure
            +(extra?'\nУточнение пользователя: '+extra:'')
    };
}

function completePlanStep(index, result, operations)
{
    if(index===null||!workspacePlan||index!==workspacePlan.next||result.error)return;
    const applied=result.applied||[];
    const files=workspacePlan.steps[index].files;
    if(!files.every(path=>applied.includes(path))||!operations.every(item=>applied.includes(item.path)))return;
    workspacePlan.next++;
    savePlan();
    renderPlan();
}

function initPlans()
{
    $('workspaceSkill').onchange=()=>
    {
        if(!selectedWorkspace)return;
        try
        {
            localStorage.setItem(planKey()+':skill',selectedSkill());
        }
        catch
        {
            workspaceStatus('Не удалось сохранить навык.');
        }
    };
    $('workspacePlanCreate').onclick=()=>
    {
        if(!selectedWorkspace||controller||workspaceBlocked()||!connected)return;
        const goal=prompt.value.trim();
        if(!goal||goal.length>1600)
        {
            workspaceStatus('Введи описание задачи в поле сообщения (до 1600 символов).');
            prompt.focus();
            return;
        }
        if(workspacePlan&&!confirm('Заменить текущий план разработки?'))return;
        sendMessage({mode:'plan'});
    };
    $('workspacePlanNext').onclick=()=>
    {
        if(controller||workspaceBlocked()||!connected)return;
        const request=planStepRequest();
        if(request)sendMessage(request);
    };
    $('workspacePlanClear').onclick=()=>
    {
        if(controller||workspaceBlocked()||!confirm('Удалить план? Файлы проекта останутся без изменений.'))return;
        workspacePlan=null;
        savePlan();
        renderPlan();
    };
}
