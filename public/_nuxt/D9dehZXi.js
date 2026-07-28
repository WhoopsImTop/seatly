import{m as e,V as r,t as a}from"./CEfplFV1.js";const i=e(()=>{const t=r();if(t.hydrate(),!t.isAuthenticated)return a("/login");if(!t.isPlatformAdmin)return a("/dashboard")});export{i as default};
