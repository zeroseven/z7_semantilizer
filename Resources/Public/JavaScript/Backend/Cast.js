class a{static array(r){return r?Array.prototype.slice.call(r):[]}static string(r){return(r||"").toString()}static integer(r){return isNaN(r)?parseInt(r||0):Math.round(r)}}export{a as Cast};
