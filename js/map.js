$(document).ready(function () {

   //Open street  Map
   var coord = [8.502112537611293, 78.11837805472993]; // <--- coordinates here

   var map = L.map('map-canvas', { scrollWheelZoom:false}).setView(coord, 19);

   L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
   maxZoom: 22,
   attribution: '&copy; <a href="https://www.google.com/maps/place/Santhi+Sweets/@8.5020701,78.1161679,17z/data=!3m1!4b1!4m5!3m4!1s0x3b039023ba687dc3:0x8a63e4276e393309!8m2!3d8.5020701!4d78.1183566">Google Map</a>'
   }).addTo(map);

   L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', {
   attribution: ''
   }).addTo(map);

   // custom icon
   var customIcon = L.icon({
   iconUrl: 'img/mapmarker.png',
   iconSize:     [64, 64], // size of the icon
   iconAnchor:   [32, 63] // point of the icon which will correspond to marker's location
   });

   // marker object, pass custom icon as option, add to map         
   var marker = L.marker(coord, {icon: customIcon}).addTo(map);
});