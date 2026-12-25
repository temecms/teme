import sys,collections
import xml.etree.ElementTree as E
f=collections.Counter(); n=collections.Counter(); T=[]
for tc in E.parse(sys.argv[1]).iter('testcase'):
    c=tc.get('class') or tc.get('classname') or tc.get('file'); t=float(tc.get('time') or 0); f[c]+=t; n[c]+=1; T.append((t,c,tc.get('name')[:90]))
print('total',round(sum(f.values())),'files',len(f),'tests',len(T))
k=int(sys.argv[2])
for c,t in f.most_common(k): print(round(t,1),n[c],c)
T.sort(reverse=True)
import bisect
v=[x[0] for x in T]
print('median',v[len(v)//2],'top100 sum',round(sum(v[:100])),'>5s',round(sum(x for x in v if x>5)),'1-5',round(sum(x for x in v if 1<x<=5)),'<=1',round(sum(x for x in v if x<=1)))
for x in T[:k]: print(round(x[0],1),x[1].split('\\')[-1],x[2])
