import { initializeApp } from "https://www.gstatic.com/firebasejs/11.0.2/firebase-app.js";
import { getDatabase } from "https://www.gstatic.com/firebasejs/11.0.2/firebase-database.js";
import { getAnalytics, isSupported } from "https://www.gstatic.com/firebasejs/11.0.2/firebase-analytics.js";

const firebaseConfig = {
  apiKey: "AIzaSyBuljrqkJmPLSKAplD0CVdAjvsFv2cCaJE",
  authDomain: "mdrict-assets.firebaseapp.com",
  databaseURL: "https://mdrict-assets-default-rtdb.asia-southeast1.firebasedatabase.app",
  projectId: "mdrict-assets",
  storageBucket: "mdrict-assets.firebasestorage.app",
  messagingSenderId: "136542520499",
  appId: "1:136542520499:web:f89da75f90d768ef611cc6",
  measurementId: "G-ZKTTLY8WHG"
};

const app = initializeApp(firebaseConfig);
export const db = getDatabase(app);

isSupported().then((supported) => {
  if (supported) getAnalytics(app);
});