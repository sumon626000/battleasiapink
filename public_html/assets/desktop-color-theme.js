import {a as getConfig, s as availableThemes, r as setTheme, i as currentTheme, t as themeEvent} from './theme-CfIzZK-Z.js';
const root=document.createElement('div');root.className='desktop-color-theme';
const toggle=document.createElement('button');toggle.type='button';toggle.className='desktop-color-toggle';toggle.textContent='Color theme';toggle.setAttribute('aria-expanded','false');toggle.setAttribute('aria-controls','desktop-colors');
const panel=document.createElement('div');panel.id='desktop-colors';panel.className='desktop-color-panel';panel.hidden=true;panel.setAttribute('role','radiogroup');panel.setAttribute('aria-label','Color theme');
function render(){panel.replaceChildren();const config=getConfig();for(const theme of availableThemes(config)){const button=document.createElement('button');button.type='button';button.className='desktop-color-swatch';button.style.background=theme.primary;button.title=theme.name;button.setAttribute('role','radio');button.setAttribute('aria-label',theme.name);button.setAttribute('aria-checked',String(theme.key===currentTheme()));button.addEventListener('click',()=>{void setTheme(theme.key);render()});panel.append(button)}}
toggle.addEventListener('click',()=>{panel.hidden=!panel.hidden;toggle.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)render()});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!panel.hidden){panel.hidden=true;toggle.setAttribute('aria-expanded','false');toggle.focus()}});
window.addEventListener(themeEvent,render);root.append(toggle,panel);document.body.append(root);
