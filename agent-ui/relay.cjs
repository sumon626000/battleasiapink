// Loopback invalidation only. Order data stays in the authenticated API.
const http=require('node:http')
const {WebSocketServer}=require('ws')
const valid=s=>/^[a-f0-9]{64}$/.test(s)
const rooms=new Map()
const server=http.createServer((req,res)=>{
 const room=req.headers['x-trial-channel']
 if(req.method!=='POST'||req.headers.origin||!valid(room))return res.writeHead(403).end()
 for(const client of rooms.get(room)||[])if(client.readyState===1)client.send('refresh')
 res.writeHead(204).end()
})
const ws=new WebSocketServer({server,maxPayload:100,verifyClient:({origin})=>/^http:\/\/(localhost|127\.0\.0\.1):813[89]$/.test(origin)})
ws.on('connection',client=>{
 let room
 const timeout=setTimeout(()=>client.close(),5000)
 client.on('error',()=>client.terminate())
 client.on('message',msg=>{
  if(room||!valid(String(msg)))return client.close()
  clearTimeout(timeout)
  room=String(msg)
  if(!rooms.has(room))rooms.set(room,new Set())
  rooms.get(room).add(client)
  client.send('ready')
 })
 client.on('close',()=>{
  clearTimeout(timeout)
  const group=rooms.get(room)
  if(group){group.delete(client);if(!group.size)rooms.delete(room)}
 })
})
server.listen(8146,'127.0.0.1')
