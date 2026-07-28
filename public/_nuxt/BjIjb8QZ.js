import{m as a,V as r,t as e}from"./CEfplFV1.js";const s=a(()=>{const t=r();if(t.hydrate(),t.isAuthenticated)return t.isPlatformAdmin&&!t.tenant?e("/platform"):e("/dashboard")});export{s as default};
